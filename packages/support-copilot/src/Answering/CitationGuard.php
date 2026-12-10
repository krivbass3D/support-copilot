<?php

namespace Krivbass3d\SupportCopilot\Answering;

/**
 * Checks the model's answer sentence by sentence before the customer sees it:
 *
 * - markers pointing to sources that were not given are removed;
 * - a sentence without a valid marker is dropped (no claim without a source);
 *   order tool results count as sources ([O1], [O2], ...), their markers are
 *   removed from the text because the orders are shown as cards;
 * - a sentence that cites a product and talks about price or stock is dropped,
 *   because those facts come from the shop database, never from the model.
 *
 * Kept markers are renumbered 1..n in order of first use.
 */
final class CitationGuard
{
    public const NO_CITATION = 'no_citation';

    public const PRICE_OR_STOCK = 'price_or_stock';

    /** Money amounts: "54,99 €", "€54.99", "20 EUR", "10 Euro", "10 евро". */
    private const MONEY = '/\d[\d.,]*\s*(?:€|eur\b|euro|евро)|€\s*\d/iu';

    /**
     * Price and stock words (German, English, Russian), matched as substrings
     * so German compounds and Russian word endings count too.
     */
    private const PRICE_OR_STOCK_WORDS = '/preis|kostet|kosten |günstig|rabatt|reduziert|lager|vorrätig|verfügbar|lieferbar|ausverkauft|vergriffen|vorbestell'
        .'|\bprice|\bcosts?\b|\bcheap|discount|\bsale\b|in stock|out of stock|sold out|\bavailab|pre-?order'
        .'|(?<!\p{L})цен(?:а|ы|у|е|ой|ам|ами|ах)?(?!\p{L})|стоит|стоят|стоимост|скидк|дешев|дёшев|распрода'
        .'|в наличии|наличие|на складе|(?<!\p{L})доступ(?:ен|на|но|ны)(?!\p{L})|предзаказ/iu';

    /** A dot after a short word, a number or a common abbreviation. */
    private const ABBREVIATION = '/(?:(?<![\p{L}\d])\p{L}{1,2}|(?<![\p{L}\d])\d+|bzw|ca|inkl|zzgl|evtl|ggf|usw|etc|vgl|nr|std|max|min)\.$/iu';

    /**
     * @param  array<int, Citation>  $sources  all sources given to the model, by number
     * @param  array<int, mixed>  $facts  order tool results the model received, by [O#] number
     */
    public function check(string $answer, array $sources, array $facts = []): GuardResult
    {
        $kept = [];
        $removed = [];
        $renumber = [];
        $citedFacts = [];

        foreach ($this->sentences($answer) as $sentence) {
            preg_match_all('/\[(\d+)\]/', $sentence, $matches);
            $numbers = array_values(array_unique(array_map('intval', $matches[1])));
            $valid = array_values(array_filter($numbers, fn (int $number) => isset($sources[$number])));

            preg_match_all('/\[O(\d+)\]/i', $sentence, $factMatches);
            $validFacts = array_values(array_filter(
                array_unique(array_map('intval', $factMatches[1])),
                fn (int $number) => isset($facts[$number]),
            ));

            if ($valid === [] && $validFacts === []) {
                $removed[] = ['sentence' => $sentence, 'reason' => self::NO_CITATION];

                continue;
            }

            $citesProduct = array_filter($valid, fn (int $number) => $sources[$number]->productId !== null) !== [];

            if ($citesProduct && $this->mentionsPriceOrStock($sentence)) {
                $removed[] = ['sentence' => $sentence, 'reason' => self::PRICE_OR_STOCK];

                continue;
            }

            foreach ($valid as $number) {
                $renumber[$number] ??= count($renumber) + 1;
            }

            foreach ($validFacts as $number) {
                $citedFacts[$number] = $number;
            }

            // Order facts are shown as order cards: their [O#] markers are not shown.
            $renumbered = preg_replace_callback(
                '/\s*\[(\d+)\]/',
                fn (array $match) => isset($renumber[(int) $match[1]]) ? ' ['.$renumber[(int) $match[1]].']' : '',
                (string) preg_replace('/\s*\[O\d+\]/i', '', $sentence),
            ) ?? $sentence;

            // "text [1] [2] ." → "text [1][2]."
            $kept[] = trim(preg_replace(['/\]\s+\[/', '/\]\s+([.!?])/'], ['][', ']$1'], $renumbered) ?? $renumbered);
        }

        $citations = [];
        foreach ($renumber as $original => $number) {
            $source = $sources[$original];
            $citations[] = new Citation($number, $source->title, $source->url, $source->source, $source->sourceKey, $source->productId);
        }

        return new GuardResult(implode(' ', $kept), $citations, $removed, array_values($citedFacts));
    }

    /**
     * Splits into sentences after moving markers that follow the full stop
     * ("Text. [1]") in front of it ("Text [1].").
     *
     * @return list<string>
     */
    public function sentences(string $text): array
    {
        // "[1, 2]" → "[1][2]", "[O1, 2]" → "[O1][2]"
        $text = preg_replace_callback(
            '/\[(O?\d+(?:\s*,\s*O?\d+)+)\]/i',
            fn (array $match) => implode('', array_map(fn (string $n) => '['.trim($n).']', explode(',', $match[1]))),
            $text,
        ) ?? $text;

        $text = preg_replace('/([.!?])((?:\s*\[O?\d+\])+)/iu', '$2$1', $text) ?? $text;

        $sentences = [];

        foreach (preg_split('/\R+/u', trim($text), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            $buffer = '';

            foreach (preg_split('/(?<=[.!?])\s+/u', trim($line), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                $buffer = $buffer === '' ? $part : $buffer.' '.$part;

                // "z. B.", "ca.", "3. Werktag", "e.g." do not end a sentence.
                if (preg_match(self::ABBREVIATION, $buffer) === 1) {
                    continue;
                }

                $sentences[] = trim($buffer);
                $buffer = '';
            }

            if (trim($buffer) !== '') {
                $sentences[] = trim($buffer);
            }
        }

        return $sentences;
    }

    private function mentionsPriceOrStock(string $sentence): bool
    {
        return preg_match(self::MONEY, $sentence) === 1 || preg_match(self::PRICE_OR_STOCK_WORDS, $sentence) === 1;
    }
}
