<?php

namespace Krivbass3d\SupportCopilot\Orders;

/**
 * A parcel of an order as the customer may see it.
 */
final readonly class ShipmentSummary
{
    /**
     * @param  string  $direction  "outbound" or "return"
     * @param  string|null  $shippedAt  Y-m-d
     * @param  string|null  $deliveredAt  Y-m-d
     * @param  list<string>  $items  product names in the parcel
     * @param  array<string, mixed>  $internal  data for the tracking provider only (never sent to the model)
     */
    public function __construct(
        public string $carrier,
        public string $trackingNumber,
        public string $status,
        public string $statusLabel,
        public string $direction = 'outbound',
        public ?string $shippedAt = null,
        public ?string $deliveredAt = null,
        public array $items = [],
        public array $internal = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'carrier' => $this->carrier,
            'tracking_number' => $this->trackingNumber,
            'status' => $this->status,
            'status_label' => $this->statusLabel,
            'direction' => $this->direction,
            'shipped_at' => $this->shippedAt,
            'delivered_at' => $this->deliveredAt,
            'items' => $this->items,
        ];
    }
}
