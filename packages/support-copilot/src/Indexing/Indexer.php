<?php

namespace Krivbass3d\SupportCopilot\Indexing;

use Illuminate\Support\Facades\Cache;
use Krivbass3d\SupportCopilot\Embeddings\Embedder;
use Krivbass3d\SupportCopilot\Events\KnowledgeReindexed;
use Krivbass3d\SupportCopilot\Knowledge\Document;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;
use Krivbass3d\SupportCopilot\Models\Chunk;

/**
 * Synchronises the chunk table with the knowledge sources.
 *
 * Incremental: only new or changed chunks are written and (re-)embedded,
 * chunks whose document disappeared are deleted. Chunks without an
 * embedding (e.g. indexed before an API key was set) are embedded on the
 * next run.
 *
 * Each source and locale leaves a fingerprint (hash of all its chunks) in
 * the cache. With $onlyChanged a source whose fingerprint and chunk count
 * did not change is skipped (scheduled auto-reindex).
 */
class Indexer
{
    public function __construct(
        private readonly SourceRegistry $sources,
        private readonly Embedder $embedder,
        private readonly Chunker $chunker,
    ) {}

    /**
     * @param  list<string>|null  $sourceNames  null = all registered sources
     * @param  list<string>|null  $locales  null = all assistant locales
     * @param  bool  $onlyChanged  skip sources unchanged since the last run
     */
    public function run(?array $sourceNames = null, ?array $locales = null, bool $fresh = false, bool $dryRun = false, bool $onlyChanged = false): IndexReport
    {
        $report = new IndexReport($dryRun, $this->embedder->enabled());
        $sources = $sourceNames === null
            ? $this->sources->all()
            : array_map(fn (string $name) => $this->sources->get($name), array_combine($sourceNames, $sourceNames));

        /** @var list<string> $allLocales */
        $allLocales = (array) config('support-copilot.locales', []);

        foreach ($sources as $source) {
            foreach ($locales ?? $allLocales as $locale) {
                $this->sync($source, $locale, $fresh, $dryRun, $onlyChanged && ! $fresh, $report);
            }
        }

        if (! $dryRun && $report->total('created') + $report->total('updated') + $report->total('deleted') > 0) {
            rescue(fn () => event(new KnowledgeReindexed($report)));
        }

        return $report;
    }

    public static function fingerprintKey(string $source, string $locale): string
    {
        return "support-copilot:index-fingerprint:{$source}:{$locale}";
    }

    private function sync(KnowledgeSource $source, string $locale, bool $fresh, bool $dryRun, bool $onlyChanged, IndexReport $report): void
    {
        $wanted = [];
        $documents = 0;

        foreach ($source->documents($locale) as $document) {
            $documents++;
            foreach ($this->chunksOf($source, $document) as $attributes) {
                $wanted[$attributes['source_key'].'#'.$attributes['position']] = $attributes;
            }
        }

        $query = Chunk::query()->where('source', $source->name())->where('locale', $locale);
        $fingerprint = hash('sha256', (string) json_encode(array_map(fn (array $attributes) => $attributes['content_hash'], $wanted)));
        $fingerprintKey = self::fingerprintKey($source->name(), $locale);

        if ($onlyChanged
            && Cache::get($fingerprintKey) === $fingerprint
            && (clone $query)->count() === count($wanted)) {
            $report->add($source->name(), $locale, [
                'documents' => $documents,
                'unchanged' => count($wanted),
                'embedded' => $dryRun ? 0 : $this->embedMissing($source->name(), $locale),
            ]);
            $report->markSkipped($source->name(), $locale);

            return;
        }

        if ($fresh && ! $dryRun) {
            (clone $query)->delete();
        }

        /** @var array<string, Chunk> $existing */
        $existing = ($fresh && ! $dryRun ? collect() : $query->get())
            ->keyBy(fn (Chunk $chunk) => $chunk->source_key.'#'.$chunk->position)
            ->all();

        $counts = ['documents' => $documents, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted' => 0, 'embedded' => 0];

        foreach ($wanted as $id => $attributes) {
            $chunk = $existing[$id] ?? null;

            if ($chunk === null) {
                $counts['created']++;
                if (! $dryRun) {
                    Chunk::query()->create($attributes);
                }

                continue;
            }

            if ($chunk->content_hash === $attributes['content_hash']) {
                $counts['unchanged']++;

                continue;
            }

            $counts['updated']++;
            if (! $dryRun) {
                $chunk->fill($attributes + ['embedding' => null, 'embedding_model' => null])->save();
            }
        }

        $stale = array_diff_key($existing, $wanted);
        $counts['deleted'] = count($stale);

        if (! $dryRun && $stale !== []) {
            Chunk::query()->whereKey(array_map(fn (Chunk $chunk) => $chunk->id, array_values($stale)))->delete();
        }

        if (! $dryRun) {
            $counts['embedded'] = $this->embedMissing($source->name(), $locale);
            Cache::forever($fingerprintKey, $fingerprint);
        }

        $report->add($source->name(), $locale, $counts);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chunksOf(KnowledgeSource $source, Document $document): array
    {
        $keywords = implode(' ', array_unique(array_filter($document->keywords ?: [$document->title])));
        $tsConfig = (string) (config("support-copilot.search.text_search_configs.{$document->locale}") ?? 'simple');
        $chunks = [];

        foreach ($this->chunker->split($document->content) as $position => $content) {
            $attributes = [
                'source' => $source->name(),
                'source_key' => $document->key,
                'locale' => $document->locale,
                'position' => $position,
                'title' => $document->title,
                'url' => $document->url,
                'content' => $content,
                'keywords' => $keywords,
                'metadata' => $document->metadata,
                'ts_config' => $tsConfig,
            ];
            $attributes['content_hash'] = hash('sha256', (string) json_encode($attributes));
            $chunks[] = $attributes;
        }

        return $chunks;
    }

    private function embedMissing(string $source, string $locale): int
    {
        if (! $this->embedder->enabled()) {
            return 0;
        }

        $model = $this->embedder->model();
        $chunks = Chunk::query()
            ->where('source', $source)
            ->where('locale', $locale)
            ->where(fn ($query) => $query->whereNull('embedding')->orWhere('embedding_model', '!=', $model)->orWhereNull('embedding_model'))
            ->orderBy('id')
            ->get();

        if ($chunks->isEmpty()) {
            return 0;
        }

        // One batch per call, saved right away: if the provider's rate limit
        // stops the run, the next run continues with the remaining chunks.
        $embedded = 0;

        foreach ($chunks->chunk(max(1, (int) config('support-copilot.embeddings.batch_size', 20))) as $batch) {
            $batch = $batch->values();
            $vectors = $this->embedder->embedDocuments(
                $batch->map(fn (Chunk $chunk) => self::embeddingText($chunk->title, $chunk->content))->all(),
            );

            foreach ($batch as $index => $chunk) {
                $chunk->forceFill([
                    'embedding' => Chunk::vectorLiteral($vectors[$index]),
                    'embedding_model' => $model,
                ])->save();
            }

            $embedded += $batch->count();
        }

        return $embedded;
    }

    /**
     * Text that is embedded for a chunk: the title gives short sections context.
     */
    public static function embeddingText(string $title, string $content): string
    {
        return $title."\n\n".$content;
    }
}
