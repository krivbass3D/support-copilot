<?php

namespace Krivbass3d\SupportCopilot\Answering\Pipeline;

use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\CitationGuard;
use Krivbass3d\SupportCopilot\Conversations\Turn;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Search\SearchResult;
use Krivbass3d\SupportCopilot\Security\OutputGuard;
use Krivbass3d\SupportCopilot\Tools\OrderToolbox;

/**
 * Verify: CitationGuard keeps only sentences with a valid [n] / [O#] marker,
 * OutputGuard rejects leaked prompts and invented order numbers or contacts,
 * then the answer gets live product facts, cited orders and the low-confidence
 * handoff hint. Always ends the pipeline.
 */
final class VerifyStep implements PipelineStep
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly AnswerBuilder $answers,
        private readonly CitationGuard $guard,
        private readonly array $config,
        private readonly ?OrderGateway $orders = null,
        private readonly ?OutputGuard $output = null,
    ) {}

    public function name(): string
    {
        return 'verify';
    }

    public function handle(AnswerContext $context): Answer
    {
        $toolbox = $context->toolbox ?? throw new \LogicException('VerifyStep needs the toolbox of GenerateStep.');

        $context->progress('checking');
        $checked = $this->guard->check((string) ($context->structured['answer'] ?? ''), $context->sources, $toolbox->facts());
        $context->debug['removed'] = array_map(fn (array $removed) => ['sentence' => $this->answers->mask($removed['sentence'])] + $removed, $checked->removed);
        $context->debug['ms'] = (int) round((microtime(true) - $context->started) * 1000);

        if ($checked->text === '') {
            return $this->answers->productsOnly($context->named, $context->locale, $context->debug + ['reason' => 'no_cited_sentences']);
        }

        $rejected = $this->checkOutput($checked->text, $context, $toolbox);

        if ($rejected !== []) {
            return $this->answers->fallback(AnswerStatus::Blocked, $context->locale, $context->debug + ['reason' => 'output_guard', 'output' => $rejected]);
        }

        $lowConfidence = $checked->facts === [] && $this->lowConfidence($context->relevant);

        if ($lowConfidence) {
            $context->debug['low_confidence'] = true;
        }

        return new Answer(
            status: AnswerStatus::Answered,
            text: $checked->text,
            locale: $context->locale,
            citations: $checked->citations,
            products: $this->answers->productFacts([...$checked->citations, ...$context->named], $context->locale),
            debug: $context->debug,
            orders: $this->citedOrders($toolbox, $checked->facts),
            handoffSuggested: $lowConfidence && $this->answers->handoffEnabled(),
        );
    }

    /**
     * @return list<string> reasons the answer was rejected
     */
    private function checkOutput(string $text, AnswerContext $context, OrderToolbox $toolbox): array
    {
        if ($this->output === null || ! ($this->config['security']['output']['enabled'] ?? true)) {
            return [];
        }

        // What the customer wrote earlier may be repeated; earlier answers are not a source.
        $asked = implode("\n", [$context->question, ...array_map(fn (Turn $turn) => $turn->question, $context->history)]);
        $sources = implode("\n", [$asked, ...array_map(fn (SearchResult $result) => $result->chunk->content, $context->relevant)]);
        $allowed = [
            ...array_map(fn (OrderSummary $order) => $order->reference, $toolbox->orders()),
            ...($this->orders?->referencesIn($asked) ?? []),
            ...($toolbox->customer->verifiedReference !== null ? [$toolbox->customer->verifiedReference] : []),
        ];

        return $this->output->check($text, $sources, $allowed, [$context->nonce]);
    }

    /**
     * Answered only from vector neighbours with a modest similarity: no
     * keyword matched. The widget then offers a human operator.
     *
     * @param  list<SearchResult>  $relevant
     */
    private function lowConfidence(array $relevant): bool
    {
        $threshold = (float) ($this->config['handoff']['low_similarity'] ?? 0);

        if ($threshold <= 0 || $relevant === []) {
            return false;
        }

        foreach ($relevant as $result) {
            if (RetrieveStep::keywordHit($result) || ($result->similarity ?? 0) >= $threshold) {
                return false;
            }
        }

        return true;
    }

    /**
     * Orders behind the [O#] results the kept sentences cite.
     *
     * @param  list<int>  $facts
     * @return list<OrderSummary>
     */
    private function citedOrders(OrderToolbox $toolbox, array $facts): array
    {
        $references = [];
        foreach ($facts as $number) {
            foreach ($toolbox->facts()[$number] ?? [] as $reference) {
                $references[$reference] = true;
            }
        }

        return array_values(array_filter(
            $toolbox->orders(),
            fn (OrderSummary $order) => isset($references[$order->reference]),
        ));
    }
}
