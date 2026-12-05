<?php

namespace Krivbass3d\SupportCopilot\Answering;

use Illuminate\Support\Facades\Log;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\NullOrderGateway;
use Krivbass3d\SupportCopilot\Orders\NullTrackingProvider;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\SearchResult;
use Krivbass3d\SupportCopilot\Tools\OrderToolbox;
use Throwable;

/**
 * Retrieval-augmented answer: hybrid search → numbered sources → Gemini
 * (with order tools for an identified customer) → CitationGuard → live
 * product facts and order cards from the shop database.
 */
class AnswerService
{
    /**
     * @param  array<string, mixed>  $config  config('support-copilot.answering') plus provider/model and "orders"
     */
    public function __construct(
        private readonly HybridSearch $search,
        private readonly CitationGuard $guard,
        private readonly ProductFacts $products,
        private readonly array $config,
        private readonly ?OrderGateway $orders = null,
        private readonly ?TrackingProvider $tracking = null,
    ) {}

    public function ask(string $question, string $locale, ?CustomerContext $customer = null): Answer
    {
        $question = trim($question);
        $customer ??= CustomerContext::anonymous();
        $started = microtime(true);

        $results = $this->search->search($question, $locale, (int) ($this->config['max_sources'] ?? 5));
        $relevant = array_values(array_filter($results, fn (SearchResult $result) => $this->isRelevant($result)));

        $debug = ['retrieval' => $this->describe($results), 'customer' => $this->customerType($customer)];

        // An order number from someone who is not signed in or verified: ask
        // them to verify first, without calling the model.
        if ($customer->isAnonymous() && $this->orders?->referencesIn($question)) {
            return $this->fallback(AnswerStatus::NeedsVerification, $locale, $debug + ['reason' => 'order_reference_without_context']);
        }

        if ($relevant === [] && $customer->isAnonymous()) {
            return $this->asksAboutOrder($question)
                ? $this->fallback(AnswerStatus::NeedsVerification, $locale, $debug + ['reason' => 'order_question_without_context'])
                : $this->fallback(AnswerStatus::NotFound, $locale, $debug + ['reason' => 'no_relevant_sources']);
        }

        if (! $this->llmConfigured()) {
            return $this->fallback(AnswerStatus::Unavailable, $locale, $debug + ['reason' => 'llm_not_configured']);
        }

        /** @var array<int, Citation> $sources */
        $sources = [];
        foreach ($relevant as $index => $result) {
            $sources[$index + 1] = Citation::fromChunk($index + 1, $result->chunk);
        }

        $toolbox = $this->toolbox($customer, $locale);

        try {
            $response = $this->agent($locale, $toolbox)->prompt(
                $this->prompt($question, $relevant),
                provider: $this->config['provider'] ?? null,
                model: $this->config['model'] ?? null,
                timeout: (int) ($this->config['timeout'] ?? 30),
            );
        } catch (Throwable $e) {
            Log::warning('Support copilot: LLM request failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return $this->fallback(AnswerStatus::Unavailable, $locale, $debug + ['reason' => 'llm_error', 'error' => $e::class, 'tools' => $toolbox->log()]);
        }

        $structured = $response->structured;

        $debug += [
            'model' => $response->meta->model,
            'usage' => ['input' => $response->usage->inputTokens, 'output' => $response->usage->outputTokens],
            'tools' => $toolbox->log(),
            'raw_answer' => (string) ($structured['answer'] ?? ''),
        ];

        if (($structured['needs_order'] ?? false) && $customer->isAnonymous()) {
            return $this->fallback(AnswerStatus::NeedsVerification, $locale, $debug + ['reason' => 'model_needs_order']);
        }

        // Products the customer named: their live facts are shown even when the
        // model may not talk about them ("Was kostet X?").
        $named = $this->namedProducts($question, $sources);

        if (! ($structured['answerable'] ?? false) || trim((string) ($structured['answer'] ?? '')) === '') {
            return $this->productsOnly($named, $locale, $debug + ['reason' => 'model_not_answerable']);
        }

        $checked = $this->guard->check((string) $structured['answer'], $sources, $toolbox->facts());
        $debug['removed'] = $checked->removed;
        $debug['ms'] = (int) round((microtime(true) - $started) * 1000);

        if ($checked->text === '') {
            return $this->productsOnly($named, $locale, $debug + ['reason' => 'no_cited_sentences']);
        }

        return new Answer(
            status: AnswerStatus::Answered,
            text: $checked->text,
            locale: $locale,
            citations: $checked->citations,
            products: $this->productFacts([...$checked->citations, ...$named], $locale),
            debug: $debug,
            orders: $this->citedOrders($toolbox, $checked->facts),
        );
    }

    /**
     * Answer for a guest whose order number + e-mail did not match.
     */
    public function verificationFailed(string $locale): Answer
    {
        return $this->fallback(AnswerStatus::OrderNotFound, $locale, ['reason' => 'guest_verification_failed']);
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

    private function toolbox(CustomerContext $customer, string $locale): OrderToolbox
    {
        $config = (array) ($this->config['orders'] ?? []);

        return new OrderToolbox(
            $this->orders ?? new NullOrderGateway,
            $this->tracking ?? new NullTrackingProvider,
            $customer,
            $locale,
            maxCalls: (int) ($config['max_tool_calls'] ?? 6),
            recentLimit: (int) ($config['recent_limit'] ?? 5),
        );
    }

    private function asksAboutOrder(string $question): bool
    {
        $pattern = (string) ($this->config['orders']['question_pattern'] ?? '');

        return $pattern !== '' && preg_match($pattern, $question) === 1;
    }

    private function customerType(CustomerContext $customer): string
    {
        return match (true) {
            $customer->isUser() => 'user',
            $customer->isAnonymous() => 'anonymous',
            default => 'guest',
        };
    }

    /**
     * Product sources whose name appears in the question.
     *
     * @param  array<int, Citation>  $sources
     * @return list<Citation>
     */
    private function namedProducts(string $question, array $sources): array
    {
        return array_values(array_filter(
            $sources,
            fn (Citation $source) => $source->productId !== null && mb_stripos($question, $source->title) !== false,
        ));
    }

    /**
     * Answer with live product facts only, or the "not found" fallback.
     *
     * @param  list<Citation>  $named
     * @param  array<string, mixed>  $debug
     */
    private function productsOnly(array $named, string $locale, array $debug): Answer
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
     * A keyword hit (full-text or trigram) or a close enough vector match.
     * The vector signal alone always returns neighbours, even for nonsense.
     */
    private function isRelevant(SearchResult $result): bool
    {
        if ($result->rank(HybridSearch::FULLTEXT) !== null || $result->rank(HybridSearch::TRIGRAM) !== null) {
            return true;
        }

        return $result->similarity !== null
            && $result->similarity >= (float) ($this->config['min_similarity'] ?? 0.6);
    }

    /**
     * @param  list<SearchResult>  $results
     */
    public function prompt(string $question, array $results): string
    {
        $blocks = [];
        foreach ($results as $index => $result) {
            $number = $index + 1;
            $kind = isset($result->chunk->metadata['product_id']) ? 'product' : 'help page';
            $blocks[] = "[{$number}] {$result->chunk->title} ({$kind})\n".trim($result->chunk->content);
        }

        $sources = $blocks === [] ? '(no matching help pages)' : implode("\n\n", $blocks);

        return "Sources:\n\n".$sources."\n\nCustomer question:\n".$question;
    }

    private function agent(string $locale, ?OrderToolbox $toolbox = null): AnswerAgent
    {
        return new AnswerAgent(
            locale: $locale,
            shopName: (string) ($this->config['shop_name'] ?? config('app.name', 'the shop')),
            temperatureValue: (float) ($this->config['temperature'] ?? 0.2),
            toolbox: $toolbox,
            toolRounds: (int) ($this->config['orders']['tool_rounds'] ?? 2),
        );
    }

    private function llmConfigured(): bool
    {
        $provider = (string) ($this->config['provider'] ?? config('ai.default'));

        return filled(config("ai.providers.{$provider}.key"));
    }

    /**
     * @param  list<Citation>  $citations
     * @return list<ProductFact>
     */
    private function productFacts(array $citations, string $locale): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (Citation $citation) => $citation->productId, $citations), fn (?int $id) => $id !== null)));

        if ($ids === []) {
            return [];
        }

        return $this->products->forProducts(array_slice($ids, 0, (int) ($this->config['max_products'] ?? 3)), $locale);
    }

    /**
     * @param  array<string, mixed>  $debug
     */
    private function fallback(AnswerStatus $status, string $locale, array $debug): Answer
    {
        $messages = (array) ($this->config['fallback'][$status->value] ?? []);
        $text = (string) ($messages[$locale] ?? reset($messages) ?: '');

        return new Answer($status, $text, $locale, debug: $debug);
    }

    /**
     * @param  list<SearchResult>  $results
     * @return list<array<string, mixed>>
     */
    private function describe(array $results): array
    {
        return array_map(fn (SearchResult $result) => [
            'title' => $result->chunk->title,
            'url' => $result->chunk->url,
            'score' => round($result->score, 4),
            'ranks' => $result->ranks,
            'similarity' => $result->similarity !== null ? round($result->similarity, 3) : null,
            'relevant' => $this->isRelevant($result),
        ], $results);
    }
}
