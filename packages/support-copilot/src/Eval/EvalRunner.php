<?php

namespace Krivbass3d\SupportCopilot\Eval;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Sleep;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Usage\CostCalculator;
use Krivbass3d\SupportCopilot\Usage\RequestLogger;
use RuntimeException;

/**
 * Runs eval cases through the same pipeline as the widget (conversation
 * history, answer service, request log with channel "eval") and scores
 * the last answer of each case.
 */
class EvalRunner
{
    public function __construct(
        private readonly AnswerService $answers,
        private readonly ConversationStore $conversations,
        private readonly RequestLogger $logger,
        private readonly OrderGateway $orders,
        private readonly CostCalculator $costs,
        private readonly Scorer $scorer,
        private readonly int $delayMs = 0,
        private readonly int $retryDelayMs = 0,
    ) {}

    /**
     * @param  list<EvalCase>  $cases
     * @param  (Closure(array<string, mixed>): void)|null  $progress  called with each case result
     * @return list<array<string, mixed>>
     */
    public function run(array $cases, bool $live, ?Closure $progress = null): array
    {
        $results = [];

        foreach ($cases as $index => $case) {
            // Free-tier quota: pause between cases that call the model.
            if ($live && $index > 0 && $this->delayMs > 0) {
                Sleep::for($this->delayMs)->milliseconds();
            }

            $result = $this->runCase($case, $live);

            // One retry after a rate limit or outage.
            if ($live && $result['status'] === AnswerStatus::Unavailable->value && $result['reason'] === 'llm_error') {
                if ($this->retryDelayMs > 0) {
                    Sleep::for($this->retryDelayMs)->milliseconds();
                }
                $result = $this->runCase($case, $live) + ['retried' => true];
            }

            $results[] = $result;
            $progress?->__invoke($result);
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     */
    public function runCase(EvalCase $case, bool $live): array
    {
        $customer = $this->customer($case);
        $token = null;
        $tokens = 0;
        $cost = 0.0;
        $ms = 0;
        $answer = null;

        foreach ($case->turns as $question) {
            $this->logger->begin();
            [$conversation, $token] = $this->conversations->open($token, $case->locale, $customer ?? CustomerContext::anonymous());

            $started = microtime(true);
            $answer = $customer === null
                ? $this->answers->verificationFailed($case->locale)
                : $this->answers->ask($question, $case->locale, $customer, null, $this->conversations->history($conversation));
            $ms = (int) round((microtime(true) - $started) * 1000);

            $this->conversations->record($conversation, $question, $answer);
            $log = $this->logger->record($question, $answer, RequestLog::CHANNEL_EVAL, $conversation->id);

            [$turnTokens, $turnCost] = $this->usage($answer, $log);
            $tokens += $turnTokens;
            $cost += $turnCost;
        }

        /** @var Answer $answer */
        return $this->scorer->score($case, $answer, $live) + [
            'ms' => $ms,
            'tokens' => $tokens,
            'cost_eur' => round($cost, 6),
            'model' => isset($answer->debug['model']) ? (string) $answer->debug['model'] : null,
        ];
    }

    /**
     * The asking customer; null when the guest's order number + e-mail do not
     * match (the widget then answers "order not found").
     */
    public function customer(EvalCase $case): ?CustomerContext
    {
        if (isset($case->as['user'])) {
            /** @var class-string<Model> $model */
            $model = (string) config('auth.providers.users.model');
            $id = $model::query()->where('email', $case->as['user'])->value('id');

            if ($id === null) {
                throw new RuntimeException("Eval case [{$case->id}]: user not found. Seed the demo customers first.");
            }

            return CustomerContext::user((int) $id);
        }

        if (isset($case->as['guest'])) {
            $reference = $this->orders->verifyGuest($case->as['guest']['order'], $case->as['guest']['email']);

            return $reference !== null ? CustomerContext::guestOrder($reference) : null;
        }

        return CustomerContext::anonymous();
    }

    /**
     * Tokens and estimated cost of one turn: from the request log row, or from
     * the answer when the log is off (embedding tokens are then unknown).
     *
     * @return array{0: int, 1: float}
     */
    private function usage(Answer $answer, ?RequestLog $log): array
    {
        if ($log !== null) {
            return [$log->input_tokens + $log->output_tokens + $log->embedding_tokens, (float) $log->cost_eur];
        }

        $input = (int) ($answer->debug['usage']['input'] ?? 0);
        $output = (int) ($answer->debug['usage']['output'] ?? 0);

        return [$input + $output, $this->costs->cost($input, $output, 0)];
    }
}
