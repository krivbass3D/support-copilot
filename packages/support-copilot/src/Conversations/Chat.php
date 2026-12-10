<?php

namespace Krivbass3d\SupportCopilot\Conversations;

use Closure;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Usage\RequestLogger;

/**
 * One chat turn: continue (or start) the conversation, answer with its
 * history, store question and answer, write the request log.
 */
class Chat
{
    public function __construct(
        private readonly AnswerService $answers,
        private readonly ConversationStore $conversations,
        private readonly RequestLogger $logger,
    ) {}

    /**
     * @param  CustomerContext|null  $customer  null when a guest's order check failed
     * @param  (Closure(string): void)|null  $progress
     * @param  string  $channel  "api" or "stream", for the request log
     * @return array{0: Answer, 1: string, 2: int|null} the answer, the conversation token and the
     *                                                  request log id (for feedback; null when logging is off)
     */
    public function ask(string $question, string $locale, ?CustomerContext $customer, ?string $token, ?Closure $progress = null, string $channel = 'api'): array
    {
        $this->logger->begin();

        [$conversation, $token] = $this->conversations->open($token, $locale, $customer ?? CustomerContext::anonymous());

        $answer = $customer === null
            ? $this->answers->verificationFailed($locale)
            : $this->answers->ask($question, $locale, $customer, $progress, $this->conversations->history($conversation));

        $this->conversations->record($conversation, $question, $answer);
        $log = $this->logger->record($question, $answer, $channel, $conversation->id);

        return [$answer, $token, $log?->id];
    }
}
