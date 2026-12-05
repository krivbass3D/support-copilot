<?php

namespace Krivbass3d\SupportCopilot\Answering;

use Illuminate\Support\Facades\Log;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\SearchResult;
use Throwable;

/**
 * Retrieval-augmented answer: hybrid search → numbered sources → Gemini →
 * CitationGuard → live product facts from the shop database.
 */
class AnswerService
{
    /**
     * @param  array<string, mixed>  $config  config('support-copilot.answering') plus provider/model
     */
    public function __construct(
        private readonly HybridSearch $search,
        private readonly CitationGuard $guard,
        private readonly ProductFacts $products,
        private readonly array $config,
    ) {}

    public function ask(string $question, string $locale): Answer
    {
        $question = trim($question);
        $started = microtime(true);

        $results = $this->search->search($question, $locale, (int) ($this->config['max_sources'] ?? 5));
        $relevant = array_values(array_filter($results, fn (SearchResult $result) => $this->isRelevant($result)));

        $debug = ['retrieval' => $this->describe($results)];

        if ($relevant === []) {
            return $this->fallback(AnswerStatus::NotFound, $locale, $debug + ['reason' => 'no_relevant_sources']);
        }

        if (! $this->llmConfigured()) {
            return $this->fallback(AnswerStatus::Unavailable, $locale, $debug + ['reason' => 'llm_not_configured']);
        }

        /** @var array<int, Citation> $sources */
        $sources = [];
        foreach ($relevant as $index => $result) {
            $sources[$index + 1] = Citation::fromChunk($index + 1, $result->chunk);
        }

        try {
            $response = $this->agent($locale)->prompt(
                $this->prompt($question, $relevant),
                provider: $this->config['provider'] ?? null,
                model: $this->config['model'] ?? null,
                timeout: (int) ($this->config['timeout'] ?? 30),
            );
        } catch (Throwable $e) {
            Log::warning('Support copilot: LLM request failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return $this->fallback(AnswerStatus::Unavailable, $locale, $debug + ['reason' => 'llm_error', 'error' => $e::class]);
        }

        $structured = $response->structured;

        $debug += [
            'model' => $response->meta->model,
            'usage' => ['input' => $response->usage->inputTokens, 'output' => $response->usage->outputTokens],
            'raw_answer' => (string) ($structured['answer'] ?? ''),
        ];

        // Products the customer named: their live facts are shown even when the
        // model may not talk about them ("Was kostet X?").
        $named = $this->namedProducts($question, $sources);

        if (! ($structured['answerable'] ?? false) || trim((string) ($structured['answer'] ?? '')) === '') {
            return $this->productsOnly($named, $locale, $debug + ['reason' => 'model_not_answerable']);
        }

        $checked = $this->guard->check((string) $structured['answer'], $sources);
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
        );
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

        return "Sources:\n\n".implode("\n\n", $blocks)."\n\nCustomer question:\n".$question;
    }

    private function agent(string $locale): AnswerAgent
    {
        return new AnswerAgent(
            locale: $locale,
            shopName: (string) ($this->config['shop_name'] ?? config('app.name', 'the shop')),
            temperatureValue: (float) ($this->config['temperature'] ?? 0.2),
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
