<?php

namespace Krivbass3d\SupportCopilot\Answering;

final readonly class GuardResult
{
    /**
     * @param  list<Citation>  $citations  renumbered 1..n
     * @param  list<array{sentence: string, reason: string}>  $removed
     */
    public function __construct(
        public string $text,
        public array $citations,
        public array $removed,
    ) {}
}
