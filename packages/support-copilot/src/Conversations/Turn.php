<?php

namespace Krivbass3d\SupportCopilot\Conversations;

/**
 * An earlier question and, if the assistant answered it, the answer text
 * without source markers and the URLs of the sources it cited. Personal
 * data in the question is masked.
 */
final readonly class Turn
{
    /**
     * @param  list<string>  $sources  URLs of the sources the answer cited
     */
    public function __construct(
        public string $question,
        public ?string $answer = null,
        public array $sources = [],
    ) {}
}
