<?php

namespace Krivbass3d\SupportCopilot\Usage;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Events\AnswerGiven;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Security\PiiMasker;
use Throwable;

/**
 * Writes one request log row per answered question: masked question,
 * outcome, tokens, estimated cost, duration. A failure here never breaks
 * the answer.
 */
class RequestLogger
{
    public const MAX_QUESTION_CHARS = 500;

    private ?float $startedAt = null;

    public function __construct(
        private readonly UsageMeter $meter,
        private readonly CostCalculator $costs,
        private readonly PiiMasker $pii,
        private readonly bool $enabled = true,
        private readonly ?DailyBudget $budget = null,
    ) {}

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Call before answering: starts the clock and clears the token meter.
     */
    public function begin(): void
    {
        $this->startedAt = microtime(true);
        $this->meter->reset();
        // A reservation left over from an answer that was never recorded.
        $this->budget?->release();
    }

    /**
     * Writes the row, then releases the answer's budget reservation: from
     * now on its real cost counts.
     */
    public function record(string $question, Answer $answer, string $channel, ?int $conversationId = null): ?RequestLog
    {
        try {
            return $this->write($question, $answer, $channel, $conversationId);
        } finally {
            $this->budget?->release();
            $this->announce($question, $answer, $channel, $conversationId);
        }
    }

    private function announce(string $question, Answer $answer, string $channel, ?int $conversationId): void
    {
        if ($channel === RequestLog::CHANNEL_EVAL) {
            return;
        }

        // A failing listener is reported, but never breaks the answer.
        rescue(fn () => event(new AnswerGiven($answer, $this->pii->mask(trim($question))->text, $channel, $conversationId)));
    }

    private function write(string $question, Answer $answer, string $channel, ?int $conversationId): ?RequestLog
    {
        if (! $this->enabled) {
            return null;
        }

        $debug = $answer->debug;
        $input = (int) ($debug['usage']['input'] ?? 0);
        $output = (int) ($debug['usage']['output'] ?? 0);
        $embedding = $this->meter->embeddingTokens();
        $duration = $this->startedAt !== null ? (int) round((microtime(true) - $this->startedAt) * 1000) : 0;
        $this->startedAt = null;
        $this->meter->reset();

        try {
            return RequestLog::query()->create([
                'conversation_id' => $conversationId,
                'channel' => $channel,
                'locale' => $answer->locale,
                'customer_type' => (string) ($debug['customer'] ?? 'guest'),
                'status' => $answer->status->value,
                'reason' => isset($debug['reason']) ? Str::limit((string) $debug['reason'], 48, '') : null,
                'question' => Str::limit($this->pii->mask(trim($question))->text, self::MAX_QUESTION_CHARS),
                'model' => isset($debug['model']) ? (string) $debug['model'] : null,
                'input_tokens' => $input,
                'output_tokens' => $output,
                'embedding_tokens' => $embedding,
                'cost_eur' => $this->costs->cost($input, $output, $embedding),
                'duration_ms' => $duration,
                'tools' => array_values(array_map(fn (array $call) => (string) ($call['tool'] ?? ''), (array) ($debug['tools'] ?? []))),
                'handoff_suggested' => $answer->handoffSuggested,
            ]);
        } catch (Throwable $e) {
            Log::warning('Support copilot: request log failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return null;
        }
    }
}
