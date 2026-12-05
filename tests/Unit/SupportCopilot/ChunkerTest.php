<?php

use Krivbass3d\SupportCopilot\Indexing\Chunker;

it('keeps short text as one chunk', function () {
    expect((new Chunker(100))->split("  Kurzer Text.\r\n\r\nZweiter Absatz.  "))
        ->toBe(["Kurzer Text.\n\nZweiter Absatz."]);
});

it('returns nothing for empty text', function () {
    expect((new Chunker(100))->split("  \n "))->toBe([]);
});

it('splits long text at paragraph boundaries and packs paragraphs', function () {
    $paragraphs = [str_repeat('a', 40), str_repeat('b', 40), str_repeat('c', 40)];

    $chunks = (new Chunker(90))->split(implode("\n\n", $paragraphs));

    expect($chunks)->toBe([$paragraphs[0]."\n\n".$paragraphs[1], $paragraphs[2]]);
});

it('splits an over-long paragraph into sentences, then hard at the limit', function () {
    $sentence = str_repeat('x', 30).'.';
    $chunks = (new Chunker(50))->split("{$sentence} {$sentence} ".str_repeat('y', 120));

    expect(array_map('mb_strlen', $chunks))->each->toBeLessThanOrEqual(50)
        ->and(implode('', $chunks))->toContain(str_repeat('x', 30))
        ->and(count($chunks))->toBe(5);
});

it('counts characters, not bytes', function () {
    expect((new Chunker(10))->split('Größenwahn'))->toBe(['Größenwahn']);
});
