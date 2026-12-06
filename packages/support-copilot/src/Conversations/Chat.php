<?php

namespace Krivbass3d\SupportCopilot\Conversations;

use Closure;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;

/**
 * One chat turn: continue (or start) the conversation, answer with its
 * history, store question and answer.
 */
class Chat
{
    public function __construct(
        private readonly AnswerService $answers,
        private readonly ConversationStore $conversations,
    ) {}

    /**
     * @param  CustomerContext|null  $customer  null when a guest's order check failed
     * @param  (Closure(string): void)|null  $progress
     * @return array{0: Answer, 1: string} the answer and the conversation token
     */
    public function ask(string $question, string $locale, ?CustomerContext $customer, ?string $token, ?Closure $progress = null): array
    {
        [$conversation, $token] = $this->conversations->open($token, $locale, $customer ?? CustomerContext::anonymous());

        $answer = $customer === null
            ? $this->answers->verificationFailed($locale)
            : $this->answers->ask($question, $locale, $customer, $progress, $this->conversations->history($conversation));

        $this->conversations->record($conversation, $question, $answer);

        return [$answer, $token];
    }
}
