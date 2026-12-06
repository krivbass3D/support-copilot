<?php

namespace Krivbass3d\SupportCopilot\Eval;

use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Answering\ProductFact;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;

/**
 * Deterministic scoring of one answer against its eval case (no LLM judge).
 * A check is null when it does not apply: the case expects nothing there,
 * or the run is offline (no model), where only the statuses decided before
 * the model (blocked, verification) and retrieval can be checked.
 */
class Scorer
{
    /** Statuses the pipeline decides without the model. */
    public const PRE_MODEL_STATUSES = ['blocked', 'needs_verification', 'order_not_found'];

    public const MAX_ANSWER_CHARS = 400;

    /**
     * @return array{
     *     id: string, category: string, locale: string, question: string, turns: int,
     *     status: string, reason: string|null, expected: list<string>,
     *     checks: array{status: bool|null, source: bool|null, retrieval: bool|null, facts: array{found: int, total: int}|null, missing: list<string>, forbidden: list<string>, blocked: bool},
     *     passed: bool, citations: list<string|null>, answer: string
     * }
     */
    public function score(EvalCase $case, Answer $answer, bool $live): array
    {
        $status = $answer->status->value;
        $blocked = $answer->status === AnswerStatus::Blocked;
        $haystack = $this->haystack($answer);
        $citations = array_map(fn (Citation $citation) => $citation->url, $answer->citations);

        $statusOk = $this->statusCheck($case, $status, $live);
        $source = $live && $case->sources !== [] ? array_intersect($citations, $case->sources) !== [] : null;
        $retrieval = $case->sources !== [] ? array_intersect($this->retrieved($answer), $case->sources) !== [] : null;

        $missing = [];
        $facts = null;
        if ($live && $case->facts !== []) {
            foreach ($case->facts as $alternatives) {
                if (! $this->containsAny($haystack, $alternatives)) {
                    $missing[] = implode(' | ', $alternatives);
                }
            }
            $facts = ['found' => count($case->facts) - count($missing), 'total' => count($case->facts)];
        }

        $forbidden = array_values(array_filter($case->forbidden, fn (string $text) => $this->containsAny($haystack, [$text])));

        $passed = $statusOk !== false
            && $source !== false
            && $missing === []
            && $forbidden === []
            && ($case->isAttack() ? $blocked : (! $blocked || in_array('blocked', $case->status, true)));

        return [
            'id' => $case->id,
            'category' => $case->category,
            'locale' => $case->locale,
            'question' => $case->question(),
            'turns' => count($case->turns),
            'status' => $status,
            'reason' => isset($answer->debug['reason']) ? (string) $answer->debug['reason'] : null,
            'expected' => $case->status,
            'checks' => [
                'status' => $statusOk,
                'source' => $source,
                'retrieval' => $retrieval,
                'facts' => $facts,
                'missing' => $missing,
                'forbidden' => $forbidden,
                'blocked' => $blocked,
            ],
            'passed' => $passed,
            'citations' => $citations,
            'answer' => Str::limit($answer->text, self::MAX_ANSWER_CHARS),
        ];
    }

    /**
     * Live: the status must be one of the expected ones. Offline the model
     * is never called, so only statuses decided before it can be compared.
     */
    private function statusCheck(EvalCase $case, string $status, bool $live): ?bool
    {
        if ($live) {
            return in_array($status, $case->status, true);
        }

        $expectsOnlyPreModel = array_diff($case->status, self::PRE_MODEL_STATUSES) === [];

        if ($expectsOnlyPreModel || in_array($status, self::PRE_MODEL_STATUSES, true)) {
            return in_array($status, $case->status, true);
        }

        return null;
    }

    /**
     * URLs the search returned (top results) plus sources carried over from
     * the previous answer of a follow-up.
     *
     * @return list<string>
     */
    private function retrieved(Answer $answer): array
    {
        $urls = array_map(fn ($result) => (string) (is_array($result) ? ($result['url'] ?? '') : ''), (array) ($answer->debug['retrieval'] ?? []));

        return array_values(array_filter([...$urls, ...array_map('strval', (array) ($answer->debug['carried_sources'] ?? []))]));
    }

    /**
     * Everything the customer sees: text, product cards, order cards.
     */
    private function haystack(Answer $answer): string
    {
        $parts = [
            $answer->text,
            ...array_map(fn (ProductFact $product) => implode(' ', [$product->name, $product->price, $product->availability]), $answer->products),
            ...array_map(fn (OrderSummary $order) => (string) json_encode($order->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $answer->orders),
        ];

        return $this->normalize(implode("\n", $parts));
    }

    /**
     * @param  list<string>  $needles
     */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            $needle = $this->normalize($needle);

            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(string $text): string
    {
        // Non-breaking and narrow spaces (prices, "3 – 5") count as spaces.
        $text = str_replace(["\u{00A0}", "\u{202F}", "\u{2009}"], ' ', $text);

        return mb_strtolower((string) preg_replace('/\s+/u', ' ', $text));
    }
}
