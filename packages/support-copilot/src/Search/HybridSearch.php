<?php

namespace Krivbass3d\SupportCopilot\Search;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Krivbass3d\SupportCopilot\Embeddings\Embedder;
use Krivbass3d\SupportCopilot\Models\Chunk;

/**
 * Hybrid retrieval over the chunk table, limited to one locale:
 *
 *  - vector:   cosine distance to the query embedding (if embeddings are enabled),
 *  - fulltext: Postgres FTS in the locale's language, terms OR-ed, ts_rank_cd,
 *  - trigram:  pg_trgm word_similarity of query words against titles/keywords,
 *              which catches German compounds ("Ersatzteil" → "Ersatzteilservice")
 *              and typos that stemming misses.
 *
 * The three ranked lists are fused with RRF.
 */
class HybridSearch
{
    public const VECTOR = 'vector';

    public const FULLTEXT = 'fulltext';

    public const TRIGRAM = 'trigram';

    /** Words ignored for trigram matching (FTS has its own stop word lists). */
    private const STOP_WORDS = [
        'aber', 'alle', 'auch', 'auf', 'bei', 'bin', 'bis', 'dass', 'dein', 'deine', 'denn', 'der', 'die', 'das', 'dem', 'den', 'des',
        'durch', 'eine', 'einem', 'einen', 'einer', 'eines', 'euch', 'euer', 'für', 'gibt', 'habe', 'haben', 'hast', 'hat', 'ich',
        'ihr', 'ihre', 'kann', 'kannst', 'könnt', 'mein', 'meine', 'meinen', 'meiner', 'mich', 'mir', 'mit', 'muss', 'nach', 'nicht',
        'noch', 'oder', 'ohne', 'schon', 'sein', 'sind', 'über', 'und', 'uns', 'unter', 'viel', 'vom', 'von', 'warum', 'was', 'welche',
        'welcher', 'wenn', 'werden', 'wie', 'wieso', 'wird', 'wo', 'woher', 'wohin', 'wann', 'zum', 'zur',
        'about', 'after', 'also', 'and', 'are', 'can', 'could', 'does', 'from', 'have', 'how', 'into', 'just', 'many', 'much', 'must',
        'that', 'the', 'their', 'there', 'this', 'what', 'when', 'where', 'which', 'while', 'who', 'why', 'will', 'with', 'would',
        'your', 'yours',
    ];

    public function __construct(
        private readonly Embedder $embedder,
        private readonly ReciprocalRankFusion $fusion,
        private readonly int $candidates = 20,
        private readonly float $trigramThreshold = 0.4,
    ) {}

    /**
     * @param  list<string>|null  $sources  restrict to these source names
     * @return list<SearchResult>
     */
    public function search(string $query, string $locale, int $limit = 5, ?array $sources = null): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $similarities = $this->vectorSimilarities($query, $locale, $sources);

        $rankings = array_filter([
            self::VECTOR => array_keys($similarities),
            self::FULLTEXT => $this->fulltextRanking($query, $locale, $sources),
            self::TRIGRAM => $this->trigramRanking($query, $locale, $sources),
        ]);

        $fused = array_slice($this->fusion->fuse($rankings), 0, $limit, preserve_keys: true);

        if ($fused === []) {
            return [];
        }

        $chunks = Chunk::query()->whereKey(array_keys($fused))->get()->keyBy('id');

        $results = [];
        foreach ($fused as $id => $hit) {
            $chunk = $chunks->get($id);
            if ($chunk instanceof Chunk) {
                $results[] = new SearchResult($chunk, $hit['score'], $hit['ranks'], $similarities[$id] ?? null);
            }
        }

        return $results;
    }

    /**
     * Query words used for trigram matching.
     *
     * @return list<string>
     */
    public static function terms(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn (string $word) => mb_strlen($word) >= 4 && ! in_array($word, self::STOP_WORDS, true));

        return array_slice(array_values(array_unique($words)), 0, 8);
    }

    /**
     * Nearest chunks by cosine distance.
     *
     * @param  list<string>|null  $sources
     * @return array<int, float> chunk id => cosine similarity, best first
     */
    private function vectorSimilarities(string $query, string $locale, ?array $sources): array
    {
        if (! $this->embedder->enabled()) {
            return [];
        }

        $vector = $this->embedder->embedQuery($query);

        if ($vector === null) {
            return [];
        }

        $literal = Chunk::vectorLiteral($vector);

        return $this->base($locale, $sources)
            ->whereNotNull('embedding')
            ->selectRaw('id, 1 - (embedding <=> ?::vector) as similarity', [$literal])
            ->orderByRaw('embedding <=> ?::vector', [$literal])
            ->limit($this->candidates)
            ->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->id => (float) $row->similarity])
            ->all();
    }

    /**
     * @param  list<string>|null  $sources
     * @return list<int>
     */
    private function fulltextRanking(string $query, string $locale, ?array $sources): array
    {
        $config = (string) (config("support-copilot.search.text_search_configs.{$locale}") ?? 'simple');

        // plainto_tsquery AND-s all terms; a support question rarely matches all
        // of them, so the terms are OR-ed and ranking does the rest.
        $tsquery = DB::scalar(
            "select nullif(replace(plainto_tsquery(?::regconfig, ?)::text, ' & ', ' | '), '')",
            [$config, $query],
        );

        if (! is_string($tsquery) || $tsquery === '') {
            return [];
        }

        return $this->base($locale, $sources)
            ->whereRaw('fts @@ ?::tsquery', [$tsquery])
            ->orderByRaw('ts_rank_cd(fts, ?::tsquery) desc', [$tsquery])
            ->orderBy('id')
            ->limit($this->candidates)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  list<string>|null  $sources
     * @return list<int>
     */
    private function trigramRanking(string $query, string $locale, ?array $sources): array
    {
        $terms = self::terms($query);

        if ($terms === []) {
            return [];
        }

        // Terms contain only letters and digits, so the array literal needs no escaping.
        $score = '(select coalesce(sum(s.w), 0) from (select word_similarity(t, keywords) as w from unnest(?::text[]) as t) as s where s.w >= ?)';
        $bindings = ['{'.implode(',', $terms).'}', $this->trigramThreshold];

        return $this->base($locale, $sources)
            ->whereRaw("{$score} > 0", $bindings)
            ->orderByRaw("{$score} desc", $bindings)
            ->orderBy('id')
            ->limit($this->candidates)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  list<string>|null  $sources
     */
    private function base(string $locale, ?array $sources): Builder
    {
        return DB::table('support_copilot_chunks')
            ->where('locale', $locale)
            ->when($sources !== null, fn (Builder $query) => $query->whereIn('source', $sources ?? []));
    }
}
