<?php

namespace Krivbass3d\SupportCopilot\Security;

/**
 * Replaces personal data in customer text before it reaches the embedding
 * model, the LLM or a log: e-mail addresses, IBANs, card numbers, phone
 * numbers (DE/AT/CH) and postal addresses (street + number, postcode + city).
 *
 * Names are not masked (too many false positives with product names), and
 * order numbers stay: the order tools need them. Placeholders are not mapped
 * back: the answer never needs the customer's personal data.
 */
final class PiiMasker
{
    public const EMAIL = 'email';

    public const IBAN = 'iban';

    public const CARD = 'card';

    public const PHONE = 'phone';

    public const ADDRESS = 'address';

    /** Order matters: IBANs and card numbers before phone numbers. */
    public const TYPES = [self::EMAIL, self::IBAN, self::CARD, self::PHONE, self::ADDRESS];

    private const PATTERNS = [
        self::EMAIL => ['/[\p{L}0-9._%+\-]+@[\p{L}0-9\-]+(?:\.[\p{L}0-9\-]+)*\.\p{L}{2,}/u'],
        self::IBAN => ['/\b[A-Z]{2}\d{2}(?:[ ]?[A-Z0-9]{4}){2,7}(?:[ ]?[A-Z0-9]{1,3})?\b/i'],
        self::CARD => ['/(?<![\d\-])(?:\d[ \-]?){12,18}\d(?![\d\-])/'],
        self::PHONE => [
            // +49 151 2345678, 0049 (0)30 1234567, +41 44 123 45 67
            '/(?<![\w+])(?:\+|00)\d{2,3}[\s\-\/]?(?:\(0\)[\s\-\/]?)?\d(?:[\s\-\/]?\d){5,12}(?!\d)/',
            // (030) 1234567
            '/\(0\d{2,5}\)\s?\d(?:[\s\-]?\d){4,9}(?!\d)/',
            // 0151 23456789, 030/1234567, 0511-123456
            '/(?<![\w+\-\/.,])0\d{2,5}(?:\s?[\s\-\/]\s?)?\d(?:[\s\-]?\d){3,9}(?!\d)/',
        ],
        self::ADDRESS => [
            // Hauptstraße 12, Berliner Str. 5a, Am Ring 3 (optionally ", 10115 Berlin")
            '/(?<![\p{L}\d])(?:\p{Lu}\p{L}*[\s\-])?\p{L}*(?i:straße|strasse|str\.|weg|gasse|platz|allee|ring|damm|ufer|chaussee)\s?\d{1,4}\s?[a-zA-Z]?(?![\p{L}\d])'
                .'(?:,?\s*(?:(?:D|A|CH)-)?\d{4,5}\s+\p{Lu}\p{Ll}+(?:[\s\-]\p{Lu}\p{Ll}+)?)?/u',
            // 10115 Berlin, D-80331 München, CH-8001 Zürich
            '/(?<![\p{L}\d\-])(?:(?:D|A|CH)-\d{4,5}|\d{5})\s+\p{Lu}\p{Ll}+(?:[\s\-]\p{Lu}\p{Ll}+)?/u',
        ],
    ];

    /**
     * @param  list<string>  $types  which kinds of data to mask (default: all)
     */
    public function __construct(
        private readonly array $types = self::TYPES,
        private readonly bool $enabled = true,
    ) {}

    public function mask(string $text): MaskedText
    {
        if (! $this->enabled || $text === '') {
            return new MaskedText($text);
        }

        $counts = [];
        $values = [];

        foreach (self::TYPES as $type) {
            if (! in_array($type, $this->types, true)) {
                continue;
            }

            foreach (self::PATTERNS[$type] as $pattern) {
                $text = preg_replace_callback($pattern, function (array $match) use ($type, &$counts, &$values): string {
                    if (! $this->accepts($type, $match[0])) {
                        return $match[0];
                    }

                    $counts[$type] = ($counts[$type] ?? 0) + 1;
                    $values[] = $match[0];

                    return '['.strtoupper($type).']';
                }, $text) ?? $text;
            }
        }

        return new MaskedText($text, $counts, $values);
    }

    /**
     * Personal data found in the text (for checking model output).
     *
     * @return list<string>
     */
    public function find(string $text): array
    {
        return $this->mask($text)->values;
    }

    private function accepts(string $type, string $value): bool
    {
        $digits = (string) preg_replace('/\D/', '', $value);

        return match ($type) {
            self::IBAN => strlen((string) preg_replace('/\s/', '', $value)) >= 15 && strlen($digits) >= 10,
            self::CARD => strlen($digits) >= 13 && strlen($digits) <= 19 && self::luhn($digits),
            self::PHONE => strlen($digits) >= 8 && strlen($digits) <= 15,
            default => true,
        };
    }

    private static function luhn(string $digits): bool
    {
        $sum = 0;
        $double = false;

        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $digit = (int) $digits[$i];

            if ($double && ($digit *= 2) > 9) {
                $digit -= 9;
            }

            $sum += $digit;
            $double = ! $double;
        }

        return $sum % 10 === 0;
    }
}
