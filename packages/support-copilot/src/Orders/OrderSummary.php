<?php

namespace Krivbass3d\SupportCopilot\Orders;

/**
 * An order as the customer may see it. Contains no address, name or e-mail:
 * this is what the model receives from the order tools and what the answer
 * shows as an order card.
 */
final readonly class OrderSummary
{
    /**
     * @param  string  $status  shop status code, e.g. dispatched
     * @param  string|null  $placedAt  Y-m-d
     * @param  list<array{name: string, quantity: int}>  $items
     * @param  list<ShipmentSummary>  $shipments
     * @param  string|null  $url  page where the customer sees the order
     */
    public function __construct(
        public string $reference,
        public string $status,
        public string $statusLabel,
        public ?string $placedAt,
        public string $paymentMethod,
        public string $total,
        public array $items = [],
        public array $shipments = [],
        public ?string $url = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'reference' => $this->reference,
            'status' => $this->status,
            'status_label' => $this->statusLabel,
            'placed_at' => $this->placedAt,
            'payment_method' => $this->paymentMethod,
            'total' => $this->total,
            'items' => $this->items,
            'shipments' => array_map(fn (ShipmentSummary $shipment) => $shipment->toArray(), $this->shipments),
            'url' => $this->url,
        ];
    }
}
