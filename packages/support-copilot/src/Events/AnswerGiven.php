<?php

namespace Krivbass3d\SupportCopilot\Events;

use Krivbass3d\SupportCopilot\Answering\Answer;

/**
 * A customer got an answer (widget, API or CLI; eval runs do not count).
 */
final readonly class AnswerGiven
{
    /**
     * @param  string  $question  with personal data masked
     */
    public function __construct(
        public Answer $answer,
        public string $question,
        public string $channel,
        public ?int $conversationId = null,
    ) {}
}
