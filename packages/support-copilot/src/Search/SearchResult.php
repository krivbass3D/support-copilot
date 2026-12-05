<?php

namespace Krivbass3d\SupportCopilot\Search;

use Krivbass3d\SupportCopilot\Models\Chunk;

final readonly class SearchResult
{
    /**
     * @param  array<string, int>  $ranks  1-based rank per signal: vector, fulltext, trigram
     */
    public function __construct(
        public Chunk $chunk,
        public float $score,
        public array $ranks,
    ) {}

    public function rank(string $signal): ?int
    {
        return $this->ranks[$signal] ?? null;
    }
}
