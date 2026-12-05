<?php

namespace Krivbass3d\SupportCopilot\Search;

use Krivbass3d\SupportCopilot\Models\Chunk;

final readonly class SearchResult
{
    /**
     * @param  array<string, int>  $ranks  1-based rank per signal: vector, fulltext, trigram
     * @param  float|null  $similarity  cosine similarity to the query, if found by the vector signal
     */
    public function __construct(
        public Chunk $chunk,
        public float $score,
        public array $ranks,
        public ?float $similarity = null,
    ) {}

    public function rank(string $signal): ?int
    {
        return $this->ranks[$signal] ?? null;
    }
}
