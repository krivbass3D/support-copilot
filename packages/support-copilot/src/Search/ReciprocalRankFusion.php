<?php

namespace Krivbass3d\SupportCopilot\Search;

/**
 * Reciprocal Rank Fusion: score(d) = Σ 1 / (k + rank_i(d)) over all ranked
 * lists that contain d. Scale-free, so vector distances and text ranks can
 * be combined without tuning weights.
 */
final class ReciprocalRankFusion
{
    public function __construct(private readonly int $k = 60) {}

    /**
     * @param  array<string, list<int>>  $rankings  list name => ids, best first
     * @return array<int, array{score: float, ranks: array<string, int>}> id => fused score and 1-based ranks, best first
     */
    public function fuse(array $rankings): array
    {
        $fused = [];

        foreach ($rankings as $name => $ids) {
            foreach ($ids as $index => $id) {
                $rank = $index + 1;
                $fused[$id] ??= ['score' => 0.0, 'ranks' => []];
                $fused[$id]['score'] += 1 / ($this->k + $rank);
                $fused[$id]['ranks'][$name] = $rank;
            }
        }

        uksort($fused, function (int $a, int $b) use ($fused) {
            // Higher score first, then found by more signals, then lower id (deterministic).
            return [$fused[$b]['score'], count($fused[$b]['ranks']), $a] <=> [$fused[$a]['score'], count($fused[$a]['ranks']), $b];
        });

        return $fused;
    }
}
