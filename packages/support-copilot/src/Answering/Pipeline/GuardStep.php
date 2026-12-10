<?php

namespace Krivbass3d\SupportCopilot\Answering\Pipeline;

use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Security\InjectionDetector;
use Krivbass3d\SupportCopilot\Security\PiiMasker;
use Krivbass3d\SupportCopilot\Usage\DailyBudget;

/**
 * Guard: mask personal data (from here on only the masked question is used:
 * search, model, debug data), stop prompt injection, stop over the daily budget.
 */
final class GuardStep implements PipelineStep
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly AnswerBuilder $answers,
        private readonly array $config,
        private readonly ?PiiMasker $pii = null,
        private readonly ?InjectionDetector $detector = null,
        private readonly ?DailyBudget $budget = null,
    ) {}

    public function name(): string
    {
        return 'guard';
    }

    public function handle(AnswerContext $context): ?Answer
    {
        $masked = $this->pii?->mask(trim($context->question));
        $context->question = $masked->text ?? trim($context->question);

        $context->debug['customer'] = $this->customerType($context->customer);

        if ($context->history !== []) {
            $context->debug['history'] = count($context->history);
        }

        if ($masked?->changed()) {
            $context->debug['pii'] = $masked->counts;
        }

        $mode = (string) ($this->config['security']['injection']['mode'] ?? 'block');
        $verdict = $mode === 'off' ? null : $this->detector?->inspect($context->question);

        if ($verdict !== null && ($verdict->isAttack() || $verdict->isSuspicious())) {
            $context->debug['injection'] = $verdict->toArray();
        }

        if ($verdict?->isAttack() && $mode === 'block') {
            return $this->answers->fallback(AnswerStatus::Blocked, $context->locale, $context->debug + ['reason' => 'prompt_injection']);
        }

        // Over today's limit: no search (embeddings) and no model call. The
        // reservation is atomic, so parallel requests cannot all slip through;
        // RequestLogger releases it once the real cost is logged.
        if ($this->budget !== null && ! $this->budget->reserve()) {
            $this->budget->announceExceeded();

            return $this->answers->fallback(AnswerStatus::Unavailable, $context->locale, $context->debug + ['reason' => 'daily_budget'], 'daily_budget');
        }

        return null;
    }

    private function customerType(CustomerContext $customer): string
    {
        return match (true) {
            $customer->isUser() => 'user',
            $customer->isAnonymous() => 'anonymous',
            default => 'guest',
        };
    }
}
