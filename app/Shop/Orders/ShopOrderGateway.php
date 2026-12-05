<?php

namespace App\Shop\Orders;

use App\Shop\Support\LocalizedUrl;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Orders\ShipmentSummary;
use Lunar\Models\Order;

/**
 * Lunar orders for the assistant. Authorization: a signed-in customer sees
 * orders with their user_id, a guest only the one order they verified with
 * order number + e-mail. Anything else is "not found".
 */
final class ShopOrderGateway implements OrderGateway
{
    public function __construct(private readonly OrderLookup $lookup) {}

    public function normalizeReference(string $reference): ?string
    {
        return OrderLookup::normalizeReference($reference);
    }

    public function referencesIn(string $text): array
    {
        preg_match_all('/(?<![A-Z0-9])WH[\s\-]?[A-Z0-9]{6}(?![A-Z0-9])/i', $text, $matches);

        return array_values(array_unique(array_filter(array_map(
            fn (string $match) => OrderLookup::normalizeReference($match),
            $matches[0],
        ))));
    }

    public function verifyGuest(string $reference, string $email): ?string
    {
        return $this->lookup->find($reference, $email)?->reference;
    }

    public function find(string $reference, CustomerContext $customer, string $locale): ?OrderSummary
    {
        $reference = OrderLookup::normalizeReference($reference);

        if ($reference === null || $customer->isAnonymous()) {
            return null;
        }

        if (! $customer->isUser() && $customer->verifiedReference !== $reference) {
            return null;
        }

        $order = Order::query()
            ->where('reference', $reference)
            ->when($customer->isUser(), fn ($query) => $query->where('user_id', $customer->userId))
            ->first();

        return $order instanceof Order ? $this->summary($order, $customer, $locale) : null;
    }

    public function recent(CustomerContext $customer, int $limit, string $locale): array
    {
        if (! $customer->isUser()) {
            return [];
        }

        return Order::query()
            ->where('user_id', $customer->userId)
            ->whereNotNull('placed_at')
            ->latest('placed_at')
            ->limit($limit)
            ->get()
            ->map(fn (Order $order) => $this->summary($order, $customer, $locale))
            ->values()
            ->all();
    }

    private function summary(Order $order, CustomerContext $customer, string $locale): OrderSummary
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $details = new OrderDetails($order);

            return new OrderSummary(
                reference: $details->reference(),
                status: $details->status(),
                statusLabel: $details->statusLabel(),
                placedAt: $details->placedAt()?->toDateString(),
                paymentMethod: $details->paymentMethod(),
                total: $details->total(),
                items: array_map(fn (array $item) => [
                    'name' => trim($item['name'].($item['option'] !== '' ? " ({$item['option']})" : '')),
                    'quantity' => $item['quantity'],
                ], $details->items()),
                shipments: array_map(fn (array $shipment) => new ShipmentSummary(
                    carrier: $shipment['carrier'],
                    trackingNumber: $shipment['tracking_number'],
                    status: $shipment['status_code'],
                    statusLabel: $shipment['status'],
                    direction: $shipment['direction'],
                    shippedAt: $shipment['shipped_at']?->toDateString(),
                    deliveredAt: $shipment['delivered_at']?->toDateString(),
                    items: $shipment['items'],
                    internal: [
                        'scenario' => $shipment['scenario'],
                        'meta' => $shipment['meta'],
                        'shipped_at' => $shipment['shipped_at']?->toIso8601String(),
                        'delivered_at' => $shipment['delivered_at']?->toIso8601String(),
                    ],
                ), $details->shipments()),
                url: $this->url($details->reference(), $customer, $locale),
            );
        } finally {
            app()->setLocale($previous);
        }
    }

    private function url(string $reference, CustomerContext $customer, string $locale): string
    {
        $url = $customer->isUser()
            ? LocalizedUrl::route('account.order', ['reference' => $reference], $locale)
            : LocalizedUrl::route('order-status', [], $locale);

        return (string) (parse_url($url, PHP_URL_PATH) ?: $url);
    }
}
