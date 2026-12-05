<?php

namespace Krivbass3d\SupportCopilot\Answering;

final readonly class GuardResult
{
    /**
     * @param  list<Citation>  $citations  renumbered 1..n
     * @param  list<array{sentence: string, reason: string}>  $removed
     * @param  list<int>  $facts  order tool results ([O#]) cited by kept sentences
     */
    public function __construct(
        public string $text,
        public array $citations,
        public array $removed,
        public array $facts = [],
    ) {}
}
