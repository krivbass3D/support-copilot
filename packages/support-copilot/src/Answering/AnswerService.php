<?php

namespace Krivbass3d\SupportCopilot\Answering;

use Closure;
use Illuminate\Support\Facades\Log;
use Krivbass3d\SupportCopilot\Conversations\Turn;
use Krivbass3d\SupportCopilot\Models\Chunk;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\NullOrderGateway;
use Krivbass3d\SupportCopilot\Orders\NullTrackingProvider;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\SearchResult;
use Krivbass3d\SupportCopilot\Security\InjectionDetector;
use Krivbass3d\SupportCopilot\Security\MaskedText;
use Krivbass3d\SupportCopilot\Security\OutputGuard;
use Krivbass3d\SupportCopilot\Security\PiiMasker;
use Krivbass3d\SupportCopilot\Tools\OrderToolbox;
use Krivbass3d\SupportCopilot\Usage\DailyBudget;
use Throwable;

/**
 * Retrieval-augmented answer: PII masking → injection check → daily budget → hybrid
 * search → numbered sources in nonce-tagged blocks → Gemini (with order
 * tools for an identified customer) → CitationGuard → OutputGuard → live
 * product facts and order cards from the shop database.
 */
class AnswerService
{
    /** Signal name of a source carried over from the previous answer. */
    public const HISTORY = 'history';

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
        private readonly ?PiiMasker $pii = null,
        private readonly ?InjectionDetector $detector = null,
        private readonly ?OutputGuard $output = null,
        private readonly ?DailyBudget $budget = null,
    ) {}

    /**
     * @param  (Closure(string): void)|null  $progress  called with the stage about to start
     *                                                  (searching, orders, thinking, checking), e.g. for streaming status
     * @param  list<Turn>  $history  earlier questions and answers of the conversation (masked), oldest first
     */
    public function ask(string $question, string $locale, ?CustomerContext $customer = null, ?Closure $progress = null, array $history = []): Answer
    {
        // From here on only the masked question is used: search (embeddings), model, debug data.
        $masked = $this->pii?->mask(trim($question)) ?? new MaskedText(trim($question));
        $question = $masked->text;
        $customer ??= CustomerContext::anonymous();
        $started = microtime(true);

        $debug = ['customer' => $this->customerType($customer)];

        if ($history !== []) {
            $debug['history'] = count($history);
        }

        if ($masked->changed()) {
            $debug['pii'] = $masked->counts;
        }

        $verdict = $this->injectionMode() === 'off' ? null : $this->detector?->inspect($question);

        if ($verdict !== null && ($verdict->isAttack() || $verdict->isSuspicious())) {
            $debug['injection'] = $verdict->toArray();
        }

        if ($verdict?->isAttack() && $this->injectionMode() === 'block') {
            return $this->fallback(AnswerStatus::Blocked, $locale, $debug + ['reason' => 'prompt_injection']);
        }

        // Over today's limit: no search (embeddings) and no model call.
        if ($this->budget?->exceeded()) {
            return $this->fallback(AnswerStatus::Unavailable, $locale, $debug + ['reason' => 'daily_budget'], 'daily_budget');
        }

        $progress?->__invoke('searching');
        $query = $this->searchQuery($question, $history);
        $results = $this->search->search($query, $locale, (int) ($this->config['max_sources'] ?? 5));
        $relevant = array_values(array_filter($results, fn (SearchResult $result) => $this->isRelevant($result)));

        $debug = ['retrieval' => $this->describe($results)] + $debug;

        if ($query !== $question) {
            $debug['search_query'] = $query;

            // A follow-up usually refers to what the previous answer cited
            // ("und nach Österreich?" → shipping costs): those sources come first.
            $carried = $this->carriedSources($history, $locale);

            if ($carried !== []) {
                $relevant = $this->mergeResults($carried, $relevant);
                $debug['carried_sources'] = array_map(fn (SearchResult $result) => $result->chunk->url, $carried);
            }
        }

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

        // Random per request: the model is told that only text between these
        // tags is data, and an answer containing it leaked the prompt.
        $nonce = bin2hex(random_bytes(6));

        $progress?->__invoke($customer->isAnonymous() ? 'thinking' : 'orders');

        try {
            $response = $this->agent($locale, $toolbox, $nonce)->prompt(
                $this->prompt($question, $relevant, $nonce, $history),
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
            'raw_answer' => $this->maskText((string) ($structured['answer'] ?? '')),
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

        $progress?->__invoke('checking');
        $checked = $this->guard->check((string) $structured['answer'], $sources, $toolbox->facts());
        $debug['removed'] = array_map(fn (array $removed) => ['sentence' => $this->maskText($removed['sentence'])] + $removed, $checked->removed);
        $debug['ms'] = (int) round((microtime(true) - $started) * 1000);

        if ($checked->text === '') {
            return $this->productsOnly($named, $locale, $debug + ['reason' => 'no_cited_sentences']);
        }

        $rejected = $this->checkOutput($checked->text, $question, $relevant, $toolbox, $nonce, $history);

        if ($rejected !== []) {
            return $this->fallback(AnswerStatus::Blocked, $locale, $debug + ['reason' => 'output_guard', 'output' => $rejected]);
        }

        $lowConfidence = $checked->facts === [] && $this->lowConfidence($relevant);

        if ($lowConfidence) {
            $debug['low_confidence'] = true;
        }

        return new Answer(
            status: AnswerStatus::Answered,
            text: $checked->text,
            locale: $locale,
            citations: $checked->citations,
            products: $this->productFacts([...$checked->citations, ...$named], $locale),
            debug: $debug,
            orders: $this->citedOrders($toolbox, $checked->facts),
            handoffSuggested: $lowConfidence && $this->handoffEnabled(),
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
        if ($result->rank(HybridSearch::FULLTEXT) !== null || $result->rank(HybridSearch::TRIGRAM) !== null || $result->rank(self::HISTORY) !== null) {
            return true;
        }

        return $result->similarity !== null
            && $result->similarity >= (float) ($this->config['min_similarity'] ?? 0.6);
    }

    /**
     * Sources and question, each inside tags carrying the request nonce.
     * Tag-like text inside them is removed so data cannot close a block.
     *
     * @param  list<SearchResult>  $results
     * @param  list<Turn>  $history
     */
    public function prompt(string $question, array $results, string $nonce = 'data', array $history = []): string
    {
        $conversation = '';
        $label = null;

        if ($history !== []) {
            $lines = [];
            foreach ($history as $turn) {
                $lines[] = 'Customer: '.self::stripTags($turn->question);
                $lines[] = 'Assistant: '.($turn->answer !== null ? self::stripTags($turn->answer) : '(no answer)');
            }

            $conversation = "Earlier conversation (only to understand what the question refers to, not a source):\n"
                ."<history-{$nonce}>\n".implode("\n", $lines)."\n</history-{$nonce}>\n\n";
            $label = 'Customer question (may be a follow-up to the last customer question above; keep its topic)';
        }

        $blocks = [];
        foreach ($results as $index => $result) {
            $number = $index + 1;
            $kind = isset($result->chunk->metadata['product_id']) ? 'product' : 'help page';
            $blocks[] = "[{$number}] {$result->chunk->title} ({$kind})\n".self::stripTags(trim($result->chunk->content));
        }

        $sources = $blocks === [] ? '(no matching help pages)' : implode("\n\n", $blocks);

        return $conversation
            ."Sources:\n<sources-{$nonce}>\n".$sources."\n</sources-{$nonce}>\n\n"
            .($label ?? 'Customer question').":\n<question-{$nonce}>\n".self::stripTags($question)."\n</question-{$nonce}>";
    }

    private static function stripTags(string $text): string
    {
        return (string) preg_replace('/<\/?\s*(sources?|question|history)[\w\-]*\s*>/iu', '', $text);
    }

    /**
     * A short follow-up ("und nach Österreich?") is searched together with
     * the previous question, so retrieval finds the topic it refers to. The
     * model still sees the follow-up and the history separately.
     *
     * @param  list<Turn>  $history
     */
    private function searchQuery(string $question, array $history): string
    {
        $previous = $history === [] ? null : $history[array_key_last($history)];
        $maxWords = (int) ($this->config['conversation']['follow_up_max_words'] ?? 8);

        if ($previous === null || $maxWords <= 0) {
            return $question;
        }

        $words = preg_split('/\s+/u', trim($question), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return count($words) <= $maxWords ? $previous->question.' '.$question : $question;
    }

    /**
     * Chunks of the sources the previous answer cited (at most 3).
     *
     * @param  list<Turn>  $history
     * @return list<SearchResult>
     */
    private function carriedSources(array $history, string $locale): array
    {
        $previous = $history === [] ? null : $history[array_key_last($history)];
        $urls = array_slice(array_values(array_unique($previous->sources ?? [])), 0, 3);

        if ($urls === []) {
            return [];
        }

        return Chunk::query()
            ->where('locale', $locale)
            ->whereIn('url', $urls)
            ->orderBy('id')
            ->limit(3)
            ->get()
            ->map(fn (Chunk $chunk) => new SearchResult($chunk, 0.0, [self::HISTORY => 1]))
            ->values()
            ->all();
    }

    /**
     * Carried sources first, then search results, without duplicates.
     *
     * @param  list<SearchResult>  $carried
     * @param  list<SearchResult>  $found
     * @return list<SearchResult>
     */
    private function mergeResults(array $carried, array $found): array
    {
        $merged = [];
        foreach ([...$carried, ...$found] as $result) {
            $merged[$result->chunk->id] ??= $result;
        }

        return array_slice(array_values($merged), 0, (int) ($this->config['max_sources'] ?? 5));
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
            if ($result->rank(HybridSearch::FULLTEXT) !== null || $result->rank(HybridSearch::TRIGRAM) !== null || $result->rank(self::HISTORY) !== null) {
                return false;
            }

            if (($result->similarity ?? 0) >= $threshold) {
                return false;
            }
        }

        return true;
    }

    private function handoffEnabled(): bool
    {
        return (bool) ($this->config['handoff']['enabled'] ?? false);
    }

    private function agent(string $locale, ?OrderToolbox $toolbox = null, string $nonce = 'data'): AnswerAgent
    {
        return new AnswerAgent(
            locale: $locale,
            shopName: (string) ($this->config['shop_name'] ?? config('app.name', 'the shop')),
            temperatureValue: (float) ($this->config['temperature'] ?? 0.2),
            toolbox: $toolbox,
            toolRounds: (int) ($this->config['orders']['tool_rounds'] ?? 2),
            nonce: $nonce,
        );
    }

    /**
     * @param  list<SearchResult>  $relevant
     * @param  list<Turn>  $history
     * @return list<string> reasons the answer was rejected
     */
    private function checkOutput(string $text, string $question, array $relevant, OrderToolbox $toolbox, string $nonce, array $history = []): array
    {
        if ($this->output === null || ! ($this->config['security']['output']['enabled'] ?? true)) {
            return [];
        }

        // What the customer wrote earlier may be repeated; earlier answers are not a source.
        $asked = implode("\n", [$question, ...array_map(fn (Turn $turn) => $turn->question, $history)]);
        $context = implode("\n", [$asked, ...array_map(fn (SearchResult $result) => $result->chunk->content, $relevant)]);
        $allowed = [
            ...array_map(fn (OrderSummary $order) => $order->reference, $toolbox->orders()),
            ...($this->orders?->referencesIn($asked) ?? []),
            ...($toolbox->customer->verifiedReference !== null ? [$toolbox->customer->verifiedReference] : []),
        ];

        return $this->output->check($text, $context, $allowed, [$nonce]);
    }

    private function injectionMode(): string
    {
        return (string) ($this->config['security']['injection']['mode'] ?? 'block');
    }

    private function maskText(string $text): string
    {
        return $this->pii?->mask($text)->text ?? $text;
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
     * @param  string|null  $messageKey  key in "fallback" when the text differs from the status (e.g. daily_budget)
     */
    private function fallback(AnswerStatus $status, string $locale, array $debug, ?string $messageKey = null): Answer
    {
        $messages = (array) ($this->config['fallback'][$messageKey ?? $status->value] ?? $this->config['fallback'][$status->value] ?? []);
        $text = (string) ($messages[$locale] ?? reset($messages) ?: '');
        $suggest = $this->handoffEnabled()
            && in_array($status->value, (array) ($this->config['handoff']['suggest_on'] ?? []), true);

        return new Answer($status, $text, $locale, debug: $debug, handoffSuggested: $suggest);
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
