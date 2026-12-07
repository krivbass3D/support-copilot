<?php

namespace Krivbass3d\SupportCopilot\Answering\Pipeline;

use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Answering\ProductFact;
use Krivbass3d\SupportCopilot\Answering\ProductFacts;
use Krivbass3d\SupportCopilot\Security\PiiMasker;

/**
 * Answers every step can end with: the configured fallback texts, the
 * "live product facts only" answer, and masking for debug data.
 */
final class AnswerBuilder
{
    /**
     * @param  array<string, mixed>  $config  config('support-copilot.answering') plus provider/model and "orders"
     */
    public function __construct(
        private readonly ProductFacts $products,
        private readonly array $config,
        private readonly ?PiiMasker $pii = null,
    ) {}

    /**
     * @param  array<string, mixed>  $debug
     * @param  string|null  $messageKey  key in "fallback" when the text differs from the status (e.g. daily_budget)
     */
    public function fallback(AnswerStatus $status, string $locale, array $debug, ?string $messageKey = null): Answer
    {
        $messages = (array) ($this->config['fallback'][$messageKey ?? $status->value] ?? $this->config['fallback'][$status->value] ?? []);
        $text = (string) ($messages[$locale] ?? reset($messages) ?: '');
        $suggest = $this->handoffEnabled()
            && in_array($status->value, (array) ($this->config['handoff']['suggest_on'] ?? []), true);

        return new Answer($status, $text, $locale, debug: $debug, handoffSuggested: $suggest);
    }

    /**
     * Answer with live product facts only, or the "not found" fallback.
     *
     * @param  list<Citation>  $named
     * @param  array<string, mixed>  $debug
     */
    public function productsOnly(array $named, string $locale, array $debug): Answer
    {
        $products = $this->productFacts($named, $locale);

        if ($products === []) {
            return $this->fallback(AnswerStatus::NotFound, $locale, $debug);
        }

        $citations = [];
        foreach ($named as $index => $source) {
            $citations[] = new Citation($index + 1, $source->title, $source->url, $source->source, $source->sourceKey, $source->productId);
        }

        $messages = (array) ($this->config['product_facts_text'] ?? []);
        $markers = implode('', array_map(fn (Citation $citation) => "[{$citation->number}]", $citations));

        return new Answer(
            status: AnswerStatus::Answered,
            text: str_replace(':sources', $markers, (string) ($messages[$locale] ?? reset($messages) ?: ':sources')),
            locale: $locale,
            citations: $citations,
            products: $products,
            debug: $debug + ['products_only' => true],
        );
    }

    /**
     * @param  list<Citation>  $citations
     * @return list<ProductFact>
     */
    public function productFacts(array $citations, string $locale): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (Citation $citation) => $citation->productId, $citations), fn (?int $id) => $id !== null)));

        if ($ids === []) {
            return [];
        }

        return $this->products->forProducts(array_slice($ids, 0, (int) ($this->config['max_products'] ?? 3)), $locale);
    }

    public function handoffEnabled(): bool
    {
        return (bool) ($this->config['handoff']['enabled'] ?? false);
    }

    public function mask(string $text): string
    {
        return $this->pii?->mask($text)->text ?? $text;
    }
}
