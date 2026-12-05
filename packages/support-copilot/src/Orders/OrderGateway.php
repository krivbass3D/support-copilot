<?php

namespace Krivbass3d\SupportCopilot\Orders;

/**
 * Read access to the shop's orders. The host application implements it;
 * every method must enforce the customer context itself.
 */
interface OrderGateway
{
    /**
     * Normalized order number ("wh de4ay8" → "WH-DE4AY8"), null if malformed.
     */
    public function normalizeReference(string $reference): ?string;

    /**
     * Normalized order numbers written in a text.
     *
     * @return list<string>
     */
    public function referencesIn(string $text): array;

    /**
     * Checks a guest's order number + e-mail. Returns the normalized number
     * when both match, null otherwise (never tells which one was wrong).
     */
    public function verifyGuest(string $reference, string $email): ?string;

    /**
     * The order, if it exists AND the context may see it; null otherwise.
     */
    public function find(string $reference, CustomerContext $customer, string $locale): ?OrderSummary;

    /**
     * Latest orders of a signed-in customer; empty for guests and anonymous.
     *
     * @return list<OrderSummary>
     */
    public function recent(CustomerContext $customer, int $limit, string $locale): array;
}
