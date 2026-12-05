<?php

namespace Krivbass3d\SupportCopilot\Orders;

/**
 * Default until the host application binds its own gateway: no orders.
 */
final class NullOrderGateway implements OrderGateway
{
    public function normalizeReference(string $reference): ?string
    {
        return null;
    }

    public function referencesIn(string $text): array
    {
        return [];
    }

    public function verifyGuest(string $reference, string $email): ?string
    {
        return null;
    }

    public function find(string $reference, CustomerContext $customer, string $locale): ?OrderSummary
    {
        return null;
    }

    public function recent(CustomerContext $customer, int $limit, string $locale): array
    {
        return [];
    }
}
