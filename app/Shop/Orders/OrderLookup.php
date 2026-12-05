<?php

namespace App\Shop\Orders;

use Illuminate\Database\Eloquent\Builder;
use Lunar\Models\Order;

/**
 * Finds an order for a guest by order number + e-mail address.
 *
 * Both must match; the caller must not reveal which one was wrong.
 * Shared by the storefront order status page and the assistant (step 5).
 */
final class OrderLookup
{
    public function find(string $reference, string $email): ?Order
    {
        $reference = self::normalizeReference($reference);
        $email = mb_strtolower(trim($email));

        if ($reference === null || $email === '') {
            return null;
        }

        return Order::query()
            ->where('reference', $reference)
            ->whereHas('billingAddress', fn (Builder $query) => $query->whereRaw('lower(contact_email) = ?', [$email]))
            ->first();
    }

    /**
     * "wh-de4ay8", "DE4AY8", " WH DE4AY8 " => "WH-DE4AY8"; null if the format is wrong.
     */
    public static function normalizeReference(string $reference): ?string
    {
        $compact = strtoupper((string) preg_replace('/[\s\-]+/', '', $reference));

        $prefix = rtrim(OrderReferenceGenerator::PREFIX, '-');
        if (strlen($compact) === OrderReferenceGenerator::LENGTH + strlen($prefix) && str_starts_with($compact, $prefix)) {
            $compact = substr($compact, strlen($prefix));
        }

        $normalized = OrderReferenceGenerator::PREFIX.$compact;

        return preg_match(OrderReferenceGenerator::PATTERN, $normalized) ? $normalized : null;
    }
}
