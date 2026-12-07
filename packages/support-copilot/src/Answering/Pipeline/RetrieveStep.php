<?php

namespace Krivbass3d\SupportCopilot\Answering\Pipeline;

use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Conversations\Turn;
use Krivbass3d\SupportCopilot\Models\Chunk;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\SearchResult;

/**
 * Retrieve: hybrid search (a short follow-up together with the previous
 * question, the previous answer's sources first), then stop without a model
 * call when an anonymous visitor asks about an order or nothing relevant was found.
 */
final class RetrieveStep implements PipelineStep
{
    /** Signal name of a source carried over from the previous answer. */
    public const HISTORY = 'history';

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly AnswerBuilder $answers,
        private readonly HybridSearch $search,
        private readonly array $config,
        private readonly ?OrderGateway $orders = null,
    ) {}

    public function name(): string
    {
        return 'retrieve';
    }

    public function handle(AnswerContext $context): ?Answer
    {
        $context->progress('searching');
        $context->query = $this->searchQuery($context->question, $context->history);
        $context->results = $this->search->search($context->query, $context->locale, $this->maxSources());
        $context->relevant = array_values(array_filter($context->results, fn (SearchResult $result) => $this->isRelevant($result)));

        $context->debug = ['retrieval' => $this->describe($context->results)] + $context->debug;

        if ($context->query !== $context->question) {
            $context->debug['search_query'] = $context->query;

            // A follow-up usually refers to what the previous answer cited
            // ("und nach Österreich?" → shipping costs): those sources come first.
            $carried = $this->carriedSources($context->history, $context->locale);

            if ($carried !== []) {
                $context->relevant = $this->mergeResults($carried, $context->relevant);
                $context->debug['carried_sources'] = array_map(fn (SearchResult $result) => $result->chunk->url, $carried);
            }
        }

        // An order number from someone who is not signed in or verified: ask
        // them to verify first, without calling the model.
        if ($context->customer->isAnonymous() && $this->orders?->referencesIn($context->question)) {
            return $this->stop($context, AnswerStatus::NeedsVerification, 'order_reference_without_context');
        }

        if ($context->relevant === [] && $context->customer->isAnonymous()) {
            return $this->asksAboutOrder($context->question)
                ? $this->stop($context, AnswerStatus::NeedsVerification, 'order_question_without_context')
                : $this->stop($context, AnswerStatus::NotFound, 'no_relevant_sources');
        }

        return null;
    }

    /**
     * A keyword hit (full-text or trigram) or a close enough vector match.
     * The vector signal alone always returns neighbours, even for nonsense.
     */
    private function isRelevant(SearchResult $result): bool
    {
        if (self::keywordHit($result)) {
            return true;
        }

        return $result->similarity !== null
            && $result->similarity >= (float) ($this->config['min_similarity'] ?? 0.6);
    }

    /**
     * Found by full-text, trigram or carried over from the previous answer (not by vectors alone).
     */
    public static function keywordHit(SearchResult $result): bool
    {
        return $result->rank(HybridSearch::FULLTEXT) !== null
            || $result->rank(HybridSearch::TRIGRAM) !== null
            || $result->rank(self::HISTORY) !== null;
    }

    private function stop(AnswerContext $context, AnswerStatus $status, string $reason): Answer
    {
        return $this->answers->fallback($status, $context->locale, $context->debug + ['reason' => $reason]);
    }

    private function asksAboutOrder(string $question): bool
    {
        $pattern = (string) ($this->config['orders']['question_pattern'] ?? '');

        return $pattern !== '' && preg_match($pattern, $question) === 1;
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

        return array_slice(array_values($merged), 0, $this->maxSources());
    }

    private function maxSources(): int
    {
        return (int) ($this->config['max_sources'] ?? 5);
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
