<?php

namespace Krivbass3d\SupportCopilot\Tools;

use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Orders\ShipmentSummary;
use Krivbass3d\SupportCopilot\Orders\TrackingEvent;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;

/**
 * Order tools for one question. Authorization lives in the gateway (customer
 * context fixed in code); the model only chooses which order number to ask
 * about. Each successful result is numbered [O1], [O2], ... so the answer can
 * cite it, and the orders it returned are shown as cards from the database.
 */
final class OrderToolbox
{
    private const NOT_FOUND = 'No order with this number is available to this customer. Do not guess or reveal anything else. '
        .'Tell the customer the order was not found and that they can check the number, sign in, or use the order status page.';

    /** @var array<int, list<string>> fact number => order numbers it covers */
    private array $facts = [];

    /** @var array<string, OrderSummary> */
    private array $orders = [];

    /** @var array<string, int> order number => fact number of its get_order result */
    private array $orderFacts = [];

    /** @var list<array{tool: string, order: string|null, found: bool}> */
    private array $log = [];

    public function __construct(
        private readonly OrderGateway $gateway,
        private readonly TrackingProvider $tracking,
        public readonly CustomerContext $customer,
        private readonly string $locale,
        private readonly int $maxCalls = 6,
        private readonly int $recentLimit = 5,
    ) {}

    /**
     * Tools the model may call in this context (none for anonymous visitors).
     *
     * @return list<GetOrder|ListMyOrders>
     */
    public function tools(): array
    {
        if ($this->customer->isAnonymous()) {
            return [];
        }

        $tools = [new GetOrder($this)];

        if ($this->customer->isUser()) {
            $tools[] = new ListMyOrders($this);
        }

        return $tools;
    }

    /**
     * Status, items, parcels and tracking events of one order.
     */
    public function order(string $reference): string
    {
        if ($limit = $this->limitReached('get_order', $reference)) {
            return $limit;
        }

        $order = $this->find($reference);
        $this->log[] = ['tool' => 'get_order', 'order' => $order?->reference, 'found' => $order !== null];

        if ($order === null) {
            return self::json(['found' => false, 'message' => self::NOT_FOUND]);
        }

        // The same order again: same marker, no new fact.
        if (isset($this->orderFacts[$order->reference])) {
            return self::json([
                'found' => true,
                'cite_as' => '[O'.$this->orderFacts[$order->reference].']',
                'message' => 'You already received this order above. Answer the customer now.',
            ]);
        }

        $data = $order->toArray();
        $data['shipments'] = array_map(fn (ShipmentSummary $shipment) => [
            ...$shipment->toArray(),
            'tracking_events' => array_map(fn (TrackingEvent $event) => $event->toArray(), $this->tracking->events($shipment)),
        ], $order->shipments);

        $marker = $this->fact([$order->reference]);
        $this->orderFacts[$order->reference] = count($this->facts);

        return self::json([
            'found' => true,
            'cite_as' => $marker,
            'today' => now()->toDateString(),
            'order' => $data,
            'note' => $order->shipments === [] ? 'No parcel has been handed to the carrier yet.' : null,
        ]);
    }

    public function myOrders(): string
    {
        if ($limit = $this->limitReached('list_my_orders', null)) {
            return $limit;
        }

        $orders = $this->gateway->recent($this->customer, $this->recentLimit, $this->locale);
        $this->log[] = ['tool' => 'list_my_orders', 'order' => null, 'found' => $orders !== []];

        if ($orders === []) {
            return self::json(['found' => false, 'message' => 'This customer has no orders.']);
        }

        foreach ($orders as $order) {
            $this->orders[$order->reference] = $order;
        }

        return self::json([
            'found' => true,
            'cite_as' => $this->fact(array_map(fn (OrderSummary $order) => $order->reference, $orders)),
            'orders' => array_map(fn (OrderSummary $order) => [
                'reference' => $order->reference,
                'status_label' => $order->statusLabel,
                'placed_at' => $order->placedAt,
                'total' => $order->total,
                'items' => $order->items,
            ], $orders),
        ]);
    }

    /**
     * @return array<int, list<string>>
     */
    public function facts(): array
    {
        return $this->facts;
    }

    /**
     * Orders returned by the tools, for the answer's order cards.
     *
     * @return list<OrderSummary>
     */
    public function orders(): array
    {
        return array_values($this->orders);
    }

    /**
     * @return list<array{tool: string, order: string|null, found: bool}>
     */
    public function log(): array
    {
        return $this->log;
    }

    private function find(string $reference): ?OrderSummary
    {
        $normalized = $this->gateway->normalizeReference($reference);
        $order = $normalized !== null ? $this->gateway->find($normalized, $this->customer, $this->locale) : null;

        if ($order !== null) {
            $this->orders[$order->reference] = $order;
        }

        return $order;
    }

    /**
     * @param  list<string>  $references
     */
    private function fact(array $references): string
    {
        $number = count($this->facts) + 1;
        $this->facts[$number] = $references;

        return "[O{$number}]";
    }

    private function limitReached(string $tool, ?string $reference): ?string
    {
        if (count($this->log) < $this->maxCalls) {
            return null;
        }

        $this->log[] = ['tool' => $tool, 'order' => $reference, 'found' => false];

        return self::json(['found' => false, 'message' => 'Tool call limit reached. Answer with the data you already have.']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function json(array $data): string
    {
        return (string) json_encode(array_filter($data, fn ($value) => $value !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
