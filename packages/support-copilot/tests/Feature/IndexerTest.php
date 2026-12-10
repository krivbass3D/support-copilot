<?php

use Carbon\CarbonInterval;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Sleep;
use Krivbass3d\SupportCopilot\Events\KnowledgeReindexed;
use Krivbass3d\SupportCopilot\Indexing\Indexer;
use Krivbass3d\SupportCopilot\Knowledge\Document;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;
use Krivbass3d\SupportCopilot\Models\Chunk;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Prompts\EmbeddingsPrompt;

/**
 * Registers an in-memory knowledge source "faq" with documents per locale.
 *
 * @param  array<string, list<Document>>  $documents  locale => documents
 */
function indexerSource(array $documents): KnowledgeSource
{
    $source = new class($documents) implements KnowledgeSource
    {
        /** @param array<string, list<Document>> $documents */
        public function __construct(public array $documents) {}

        public function name(): string
        {
            return 'faq';
        }

        public function documents(string $locale): iterable
        {
            return $this->documents[$locale] ?? [];
        }
    };

    app()->instance('test.faq-source', $source);
    app()->tag(['test.faq-source'], SourceRegistry::TAG);

    return $source;
}

function indexerDoc(string $key, string $content, string $locale = 'de', array $metadata = []): Document
{
    return new Document($key, $locale, "Titel {$key}", $content, "/{$locale}/hilfe/faq#{$key}", ["Titel {$key}"], $metadata);
}

function indexerRun(bool $fresh = false, bool $dryRun = false): array
{
    // Only the test source: a host app may register its own sources as well.
    return app(Indexer::class)->run(['faq'], fresh: $fresh, dryRun: $dryRun)->rows();
}

beforeEach(function () {
    config(['ai.providers.gemini.key' => null]);
});

it('creates chunks with source link, metadata and a German tsvector', function () {
    indexerSource([
        'de' => [indexerDoc('versand', 'Die Lieferung innerhalb Deutschlands dauert 1–3 Werktage.', metadata: ['page' => 'faq'])],
        'en' => [indexerDoc('versand', 'We deliver within Germany in 1–3 working days.', 'en')],
    ]);

    $rows = indexerRun();

    $chunk = Chunk::query()->where('locale', 'de')->firstOrFail();
    $stemmed = DB::scalar("select fts @@ to_tsquery('german', 'Lieferungen') from support_copilot_chunks where id = ?", [$chunk->id]);

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['source' => 'faq', 'locale' => 'de', 'documents' => 1, 'created' => 1, 'embedded' => 0])
        ->and($chunk->url)->toBe('/de/hilfe/faq#versand')
        ->and($chunk->metadata)->toBe(['page' => 'faq'])
        ->and($chunk->ts_config)->toBe('german')
        ->and($chunk->embedding)->toBeNull()
        ->and($stemmed)->toBeTrue()
        ->and(Chunk::query()->where('locale', 'en')->value('ts_config'))->toBe('english');
});

it('updates only changed chunks and deletes stale ones', function () {
    $source = indexerSource(['de' => [indexerDoc('a', 'Alt.'), indexerDoc('b', 'Bleibt.'), indexerDoc('c', 'Entfällt.')]]);
    indexerRun();
    $unchangedId = Chunk::query()->where('source_key', 'b')->value('id');

    $source->documents = ['de' => [indexerDoc('a', 'Neu.'), indexerDoc('b', 'Bleibt.'), indexerDoc('d', 'Dazu.')]];
    $rows = indexerRun();

    expect($rows[0])->toMatchArray(['created' => 1, 'updated' => 1, 'unchanged' => 1, 'deleted' => 1])
        ->and(Chunk::query()->orderBy('source_key')->pluck('source_key')->all())->toBe(['a', 'b', 'd'])
        ->and(Chunk::query()->where('source_key', 'a')->value('content'))->toBe('Neu.')
        ->and(Chunk::query()->where('source_key', 'b')->value('id'))->toBe($unchangedId);
});

it('writes nothing on a dry run', function () {
    indexerSource(['de' => [indexerDoc('a', 'Text.')]]);

    $rows = indexerRun(dryRun: true);

    expect($rows[0]['created'])->toBe(1)
        ->and(Chunk::query()->count())->toBe(0);
});

it('rebuilds everything with fresh', function () {
    indexerSource(['de' => [indexerDoc('a', 'Text.')]]);
    indexerRun();
    $id = Chunk::query()->value('id');

    $rows = indexerRun(fresh: true);

    expect($rows[0]['created'])->toBe(1)
        ->and(Chunk::query()->value('id'))->not->toBe($id);
});

it('splits long documents into numbered chunks', function () {
    config(['support-copilot.indexing.max_chunk_chars' => 60]);
    indexerSource(['de' => [indexerDoc('lang', str_repeat('Satz eins. ', 5)."\n\n".str_repeat('Satz zwei. ', 5))]]);

    indexerRun();

    expect(Chunk::query()->orderBy('position')->pluck('position')->all())->toBe([0, 1]);
});

it('embeds new and changed chunks with document task type when a key is set', function () {
    config(['ai.providers.gemini.key' => 'test-key']);
    Embeddings::fake();
    $source = indexerSource(['de' => [indexerDoc('a', 'Eins.'), indexerDoc('b', 'Zwei.')]]);

    $first = indexerRun();
    $source->documents = ['de' => [indexerDoc('a', 'Eins geändert.'), indexerDoc('b', 'Zwei.')]];
    $second = indexerRun();

    $chunk = Chunk::query()->where('source_key', 'a')->firstOrFail();
    $dimensions = DB::scalar('select vector_dims(embedding) from support_copilot_chunks where id = ?', [$chunk->id]);

    expect($first[0]['embedded'])->toBe(2)
        ->and($second[0]['embedded'])->toBe(1)
        ->and($chunk->embedding_model)->toBe('gemini/gemini-embedding-001@768')
        ->and($dimensions)->toBe(768);

    Embeddings::assertGenerated(fn (EmbeddingsPrompt $prompt) => $prompt->dimensions === 768
        && $prompt->providerOptions === ['taskType' => 'RETRIEVAL_DOCUMENT']
        && $prompt->inputs === ["Titel a\n\nEins geändert."]);
});

it('saves embeddings batch by batch so a rate-limited run can be continued', function () {
    config(['ai.providers.gemini.key' => 'test-key', 'support-copilot.embeddings.batch_size' => 2, 'support-copilot.embeddings.max_retries' => 0]);
    Sleep::fake();
    $calls = 0;
    Embeddings::fake(function (EmbeddingsPrompt $prompt) use (&$calls) {
        if (++$calls === 2) {
            throw RateLimitedException::forProvider('gemini', 429);
        }

        return array_map(fn () => Embeddings::fakeEmbedding(768), $prompt->inputs);
    });
    indexerSource(['de' => array_map(fn (int $i) => indexerDoc("doc{$i}", "Text {$i}."), range(1, 5))]);

    expect(fn () => indexerRun())->toThrow(RateLimitedException::class)
        ->and(Chunk::query()->whereNotNull('embedding')->count())->toBe(2);

    Embeddings::fake();
    $rows = indexerRun();

    expect($rows[0]['embedded'])->toBe(3)
        ->and(Chunk::query()->whereNull('embedding')->count())->toBe(0);
});

it('paces batches and retries with growing pauses after a rate limit', function () {
    config(['ai.providers.gemini.key' => 'test-key', 'support-copilot.embeddings.batch_size' => 2]);
    Sleep::fake();
    $calls = 0;
    Embeddings::fake(function (EmbeddingsPrompt $prompt) use (&$calls) {
        if (in_array(++$calls, [2, 3], true)) {
            throw RateLimitedException::forProvider('gemini', 429);
        }

        return array_map(fn () => Embeddings::fakeEmbedding(768), $prompt->inputs);
    });
    indexerSource(['de' => array_map(fn (int $i) => indexerDoc("doc{$i}", "Text {$i}."), range(1, 4))]);

    $rows = indexerRun();

    // Batch 1 → pause ≈15 s → batch 2 fails twice (30 s, 60 s) → succeeds.
    expect($rows[0]['embedded'])->toBe(4);
    Sleep::assertSlept(fn (CarbonInterval $d) => $d->totalMilliseconds > 14_000 && $d->totalMilliseconds <= 15_000);
    Sleep::assertSlept(fn (CarbonInterval $d) => (int) $d->totalMilliseconds === 30_000);
    Sleep::assertSlept(fn (CarbonInterval $d) => (int) $d->totalMilliseconds === 60_000);
});

it('gives up after the configured number of retries', function () {
    config(['ai.providers.gemini.key' => 'test-key', 'support-copilot.embeddings.max_retries' => 2]);
    Sleep::fake();
    Embeddings::fake(fn () => throw RateLimitedException::forProvider('gemini', 429));
    indexerSource(['de' => [indexerDoc('a', 'Eins.')]]);

    expect(fn () => indexerRun())->toThrow(RateLimitedException::class);
    Sleep::assertSleptTimes(2);
});

it('embeds chunks that were indexed before the key was set', function () {
    indexerSource(['de' => [indexerDoc('a', 'Eins.')]]);
    indexerRun();

    config(['ai.providers.gemini.key' => 'test-key']);
    Embeddings::fake();
    $rows = indexerRun();

    expect($rows[0])->toMatchArray(['unchanged' => 1, 'embedded' => 1])
        ->and(Chunk::query()->whereNull('embedding')->count())->toBe(0);
});

it('skips unchanged sources with onlyChanged and syncs them again once their content changes', function () {
    Event::fake([KnowledgeReindexed::class]);
    $source = indexerSource(['de' => [indexerDoc('a', 'Versand dauert 1–3 Tage.')]]);
    indexerRun();
    Event::assertDispatchedTimes(KnowledgeReindexed::class, 1);

    $report = app(Indexer::class)->run(['faq'], ['de'], onlyChanged: true);
    expect($report->skipped())->toBe(['faq.de'])
        ->and($report->total('unchanged'))->toBe(1);
    Event::assertDispatchedTimes(KnowledgeReindexed::class, 1);

    $source->documents = ['de' => [indexerDoc('a', 'Versand dauert 2–4 Tage.')]];
    $report = app(Indexer::class)->run(['faq'], ['de'], onlyChanged: true);
    expect($report->skipped())->toBe([])
        ->and($report->total('updated'))->toBe(1)
        ->and(Chunk::query()->value('content'))->toContain('2–4');
    Event::assertDispatchedTimes(KnowledgeReindexed::class, 2);
});

it('does not skip with onlyChanged when chunks went missing from the table', function () {
    indexerSource(['de' => [indexerDoc('a', 'Versand dauert 1–3 Tage.')]]);
    indexerRun();
    Chunk::query()->delete();

    $report = app(Indexer::class)->run(['faq'], ['de'], onlyChanged: true);

    expect($report->skipped())->toBe([])->and(Chunk::query()->count())->toBe(1);
});

it('schedules the auto-reindex of changed sources', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command);

    expect($commands->contains(fn (string $command) => str_contains($command, 'copilot:index --changed')))->toBeTrue();
});
