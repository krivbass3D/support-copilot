<?php

namespace App\Shop\Orders;

use App\Models\Shipment;
use App\Shop\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Lunar\Models\Country;
use Lunar\Models\Order;
use Lunar\Models\OrderAddress;
use Lunar\Models\OrderLine;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

/**
 * Customer-facing view of an order: status, items, totals, parcels.
 * Used by "My account" and the guest order status page.
 */
final class OrderDetails
{
    private const PAYMENT_METHODS = [
        'paypal' => 'PayPal',
        'card' => 'Credit card',
        'invoice' => 'Invoice',
        'prepayment' => 'Prepayment',
    ];

    private const SHIPMENT_STATUSES = [
        Shipment::STATUS_IN_TRANSIT => 'In transit',
        Shipment::STATUS_DELIVERED => 'Delivered',
        Shipment::STATUS_EXCEPTION => 'Delivery problem',
        Shipment::STATUS_RETURNED => 'Returned to sender',
    ];

    public function __construct(public readonly Order $order)
    {
        $order->loadMissing(['lines.purchasable', 'shippingAddress.country']);
    }

    public function reference(): string
    {
        return (string) $this->order->reference;
    }

    public function status(): string
    {
        return (string) $this->order->status;
    }

    public function statusLabel(): string
    {
        return OrderStatus::label($this->status());
    }

    public function statusColor(): string
    {
        return OrderStatus::color($this->status());
    }

    public function placedAt(): ?Carbon
    {
        $placedAt = $this->order->placed_at;

        return $placedAt instanceof Carbon ? $placedAt : null;
    }

    public function paymentMethod(): string
    {
        $method = (string) ($this->order->meta['payment_method'] ?? '');

        return __(self::PAYMENT_METHODS[$method] ?? $method);
    }

    /**
     * @return list<array{id: int, name: string, option: string, sku: string, quantity: int, total: string}>
     */
    public function items(): array
    {
        $items = [];

        foreach ($this->order->lines as $line) {
            /** @var OrderLine $line */
            if ($line->type === 'shipping') {
                continue;
            }

            $purchasable = $line->purchasable;
            $product = $purchasable instanceof ProductVariant ? $purchasable->product : null;
            $name = $product instanceof Product ? (string) $product->translateAttribute('name') : (string) $line->description;

            $items[] = [
                'id' => (int) $line->getKey(),
                'name' => $name !== '' ? $name : (string) $line->description,
                'option' => $purchasable instanceof ProductVariant ? $purchasable->getOption() : (string) $line->option,
                'sku' => (string) $line->identifier,
                'quantity' => (int) $line->quantity,
                'total' => Money::format(Money::cents($line->total)),
            ];
        }

        return $items;
    }

    public function shipping(): string
    {
        foreach ($this->order->lines as $line) {
            if ($line instanceof OrderLine && $line->type === 'shipping') {
                return Money::format(Money::cents($line->total));
            }
        }

        return Money::format(0);
    }

    public function tax(): string
    {
        return Money::format(Money::cents($this->order->tax_total));
    }

    public function total(): string
    {
        return Money::format(Money::cents($this->order->total));
    }

    /**
     * @return list<string>
     */
    public function shippingAddress(): array
    {
        $address = $this->order->shippingAddress;

        if (! $address instanceof OrderAddress) {
            return [];
        }

        $country = $address->country;

        return array_values(array_filter([
            trim($address->first_name.' '.$address->last_name),
            $address->line_one,
            $address->line_two,
            trim($address->postcode.' '.$address->city),
            $country instanceof Country ? $country->native : null,
        ]));
    }

    /**
     * Names of the items in a parcel.
     *
     * @param  SupportCollection<int|string, mixed>  $names  order line id => item name
     * @return list<string>
     */
    private function shipmentItems(Shipment $shipment, SupportCollection $names): array
    {
        $items = [];
        foreach ((array) ($shipment->meta['order_line_ids'] ?? []) as $id) {
            $name = (string) $names->get((int) $id, '');
            if ($name !== '') {
                $items[] = $name;
            }
        }

        return $items;
    }

    /**
     * `status` is the translated label, `status_code` the stored value; `scenario`
     * and `meta` are for the tracking mock only.
     *
     * @return list<array{carrier: string, tracking_number: string, status: string, status_code: string, scenario: string, direction: string, meta: array<string, mixed>, shipped_at: Carbon|null, delivered_at: Carbon|null, items: list<string>}>
     */
    public function shipments(): array
    {
        $names = collect($this->items())->pluck('name', 'id');

        return Shipment::query()
            ->where('order_id', $this->order->getKey())
            ->orderBy('shipped_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Shipment $shipment) => [
                'carrier' => strtoupper($shipment->carrier),
                'tracking_number' => $shipment->tracking_number,
                'status' => __(self::SHIPMENT_STATUSES[$shipment->status] ?? $shipment->status),
                'status_code' => $shipment->status,
                'scenario' => $shipment->scenario,
                'direction' => (string) ($shipment->meta['direction'] ?? 'outbound'),
                'meta' => $shipment->meta !== null ? $shipment->meta->getArrayCopy() : [],
                'shipped_at' => $shipment->shipped_at,
                'delivered_at' => $shipment->delivered_at,
                'items' => $this->shipmentItems($shipment, $names),
            ])
            ->values()
            ->all();
    }
}
