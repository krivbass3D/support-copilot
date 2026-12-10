<?php

use Krivbass3d\SupportCopilot\Search\ReciprocalRankFusion;

it('sums reciprocal ranks over all lists', function () {
    $fused = (new ReciprocalRankFusion(60))->fuse([
        'vector' => [1, 2, 3],
        'fulltext' => [3, 1],
    ]);

    expect(array_keys($fused))->toBe([1, 3, 2])
        ->and($fused[1]['score'])->toEqualWithDelta(1 / 61 + 1 / 62, 1e-12)
        ->and($fused[1]['ranks'])->toBe(['vector' => 1, 'fulltext' => 2])
        ->and($fused[2]['ranks'])->toBe(['vector' => 2]);
});

it('prefers documents found by more signals on equal score', function () {
    $fused = (new ReciprocalRankFusion(60))->fuse([
        'a' => [10, 20],
        'b' => [20, 10],
    ]);

    // Same score: lower id first (stable, deterministic).
    expect(array_keys($fused))->toBe([10, 20]);
});

it('returns nothing for empty rankings', function () {
    expect((new ReciprocalRankFusion)->fuse(['vector' => [], 'fulltext' => []]))->toBe([]);
});
