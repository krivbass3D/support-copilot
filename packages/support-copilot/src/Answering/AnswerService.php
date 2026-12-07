<?php

namespace Krivbass3d\SupportCopilot\Answering;

use Closure;
use Krivbass3d\SupportCopilot\Answering\Pipeline\AnswerBuilder;
use Krivbass3d\SupportCopilot\Answering\Pipeline\AnswerContext;
use Krivbass3d\SupportCopilot\Answering\Pipeline\GenerateStep;
use Krivbass3d\SupportCopilot\Answering\Pipeline\GuardStep;
use Krivbass3d\SupportCopilot\Answering\Pipeline\PipelineStep;
use Krivbass3d\SupportCopilot\Answering\Pipeline\RetrieveStep;
use Krivbass3d\SupportCopilot\Answering\Pipeline\VerifyStep;
use Krivbass3d\SupportCopilot\Conversations\Turn;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\SearchResult;
use Krivbass3d\SupportCopilot\Security\InjectionDetector;
use Krivbass3d\SupportCopilot\Security\OutputGuard;
use Krivbass3d\SupportCopilot\Security\PiiMasker;
use Krivbass3d\SupportCopilot\Usage\DailyBudget;
use LogicException;

/**
 * Retrieval-augmented answer as a pipeline of four steps:
 *
 *   Guard     PII masking → prompt-injection check → daily budget
 *   Retrieve  hybrid search (+ follow-up sources) → stop without a model call when nothing fits
 *   Generate  numbered sources in nonce-tagged blocks → Gemini (order tools for an identified customer)
 *   Verify    CitationGuard → OutputGuard → live product facts, order cards, handoff hint
 *
 * The step that ends the pipeline is recorded as debug "stage", next to its "reason".
 */
class AnswerService
{
    /** Signal name of a source carried over from the previous answer. */
    public const HISTORY = RetrieveStep::HISTORY;

    private readonly AnswerBuilder $answers;

    private readonly GenerateStep $generate;

    /** @var list<PipelineStep> */
    private readonly array $steps;

    /**
     * @param  array<string, mixed>  $config  config('support-copilot.answering') plus provider/model and "orders"
     */
    public function __construct(
        HybridSearch $search,
        CitationGuard $guard,
        ProductFacts $products,
        array $config,
        ?OrderGateway $orders = null,
        ?TrackingProvider $tracking = null,
        ?PiiMasker $pii = null,
        ?InjectionDetector $detector = null,
        ?OutputGuard $output = null,
        ?DailyBudget $budget = null,
    ) {
        $this->answers = new AnswerBuilder($products, $config, $pii);
        $this->generate = new GenerateStep($this->answers, $config, $orders, $tracking);
        $this->steps = [
            new GuardStep($this->answers, $config, $pii, $detector, $budget),
            new RetrieveStep($this->answers, $search, $config, $orders),
            $this->generate,
            new VerifyStep($this->answers, $guard, $config, $orders, $output),
        ];
    }

    /**
     * @param  (Closure(string): void)|null  $progress  called with the stage about to start
     *                                                  (searching, orders, thinking, checking), e.g. for streaming status
     * @param  list<Turn>  $history  earlier questions and answers of the conversation (masked), oldest first
     */
    public function ask(string $question, string $locale, ?CustomerContext $customer = null, ?Closure $progress = null, array $history = []): Answer
    {
        $context = new AnswerContext($question, $locale, $customer ?? CustomerContext::anonymous(), $history, $progress);

        foreach ($this->steps as $step) {
            $answer = $step->handle($context);

            if ($answer !== null) {
                return $answer->withDebug(['stage' => $step->name()]);
            }
        }

        throw new LogicException('The answer pipeline ended without an answer.');
    }

    /**
     * Answer for a guest whose order number + e-mail did not match.
     */
    public function verificationFailed(string $locale): Answer
    {
        return $this->answers->fallback(AnswerStatus::OrderNotFound, $locale, ['reason' => 'guest_verification_failed']);
    }

    /**
     * The prompt the model gets (see GenerateStep::prompt()).
     *
     * @param  list<SearchResult>  $results
     * @param  list<Turn>  $history
     */
    public function prompt(string $question, array $results, string $nonce = 'data', array $history = []): string
    {
        return $this->generate->prompt($question, $results, $nonce, $history);
    }
}
