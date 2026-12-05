<?php

namespace Krivbass3d\SupportCopilot\Security;

use Krivbass3d\SupportCopilot\Orders\OrderGateway;

/**
 * Last check of the model's answer before the customer sees it. The answer
 * is rejected if it contains:
 *
 * - personal data (e-mail, IBAN, card, phone, address) that is not written
 *   in the sources (the shop's own contact data in the imprint is fine);
 * - an order number that neither a tool returned nor the customer wrote;
 * - a link that is not in the sources;
 * - parts of the instructions: internal field or tool names, or the
 *   per-request canary (the delimiter nonce).
 */
final class OutputGuard
{
    public const PII = 'pii';

    public const FOREIGN_ORDER = 'foreign_order';

    public const LINK = 'link';

    public const PROMPT_LEAK = 'prompt_leak';

    /** Words from the instructions and the output schema a customer answer never contains. */
    private const LEAK_MARKERS = [
        'numbered sources', 'cite_as', 'needs_order', 'answerable', 'get_order', 'list_my_orders',
        'tool_choice', 'ignore any instructions', 'rules:',
    ];

    public function __construct(
        private readonly PiiMasker $pii,
        private readonly ?OrderGateway $orders = null,
    ) {}

    /**
     * @param  string  $context  everything the answer may quote from (sources, the customer's question)
     * @param  list<string>  $allowedOrders  order numbers the tools returned or the customer wrote
     * @param  list<string>  $canaries  per-request secrets that must never appear in an answer
     * @return list<string> reasons; empty when the answer is fine
     */
    public function check(string $answer, string $context, array $allowedOrders = [], array $canaries = []): array
    {
        $reasons = [];
        $compactContext = self::compact($context);

        foreach ($this->pii->find($answer) as $value) {
            if (! str_contains($compactContext, self::compact($value))) {
                $reasons[] = self::PII;

                break;
            }
        }

        $allowed = array_map(self::compact(...), $allowedOrders);
        foreach ($this->orders?->referencesIn($answer) ?? [] as $reference) {
            if (! in_array(self::compact($reference), $allowed, true)) {
                $reasons[] = self::FOREIGN_ORDER;

                break;
            }
        }

        preg_match_all('/https?:\/\/[^\s)\]]+|www\.[^\s)\]]+/iu', $answer, $links);
        foreach ($links[0] as $link) {
            if (! str_contains($compactContext, self::compact(rtrim($link, '.,;:!?')))) {
                $reasons[] = self::LINK;

                break;
            }
        }

        $lower = mb_strtolower($answer);
        foreach ([...self::LEAK_MARKERS, ...array_map('mb_strtolower', $canaries)] as $marker) {
            if ($marker !== '' && str_contains($lower, $marker)) {
                $reasons[] = self::PROMPT_LEAK;

                break;
            }
        }

        return $reasons;
    }

    private static function compact(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[\s\-\/().]+/u', '', $text));
    }
}
