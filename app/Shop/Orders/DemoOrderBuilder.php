<?php

namespace App\Shop\Orders;

use App\Models\Shipment;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Lunar\Base\ValueObjects\Cart\ShippingBreakdown;
use Lunar\Base\ValueObjects\Cart\ShippingBreakdownItem;
use Lunar\Base\ValueObjects\Cart\TaxBreakdown;
use Lunar\Base\ValueObjects\Cart\TaxBreakdownAmount;
use Lunar\DataTypes\Price;
use Lunar\Models\Channel;
use Lunar\Models\Country;
use Lunar\Models\Currency;
use Lunar\Models\Customer;
use Lunar\Models\Order;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use Lunar\Models\TaxRate;
use Lunar\Models\TaxRateAmount;
use Lunar\Models\TaxZone;
use Lunar\Models\TaxZoneCountry;
use Random\Randomizer;

/**
 * Builds complete demo orders directly with Lunar models (no cart):
 * lines with VAT, DHL shipping line, addresses, payment transactions
 * and shipments.
 *
 * Pricing rules (see help pages "Versand" and "Zahlung"):
 * - catalog prices are German gross prices;
 * - Austria pays the same gross price, VAT is extracted at the Austrian rate;
 * - Switzerland pays the German net price without VAT;
 * - shipping DE 4.95 (free from 50), AT 9.90 (free from 80), CH 14.90.
 *
 * @phpstan-type Address array{line_one: string, line_two?: string|null, postcode: string, city: string, country: string}
 * @phpstan-type Contact array{title?: string|null, first_name: string, last_name: string, email: string, phone?: string|null, address: Address}
 * @phpstan-type ShipmentSpec array{lines: list<string>, scenario: string, status: string, shipped_at: Carbon, delivered_at?: Carbon|null, meta?: array<string, mixed>}
 * @phpstan-type OrderSpec array{
 *     reference: string,
 *     customer: Customer|null,
 *     user_id: int|null,
 *     contact: Contact,
 *     shipping_address?: Address|null,
 *     status: string,
 *     placed_at: Carbon,
 *     payment: string,
 *     lines: list<array{variant: ProductVariant, quantity: int}>,
 *     shipments?: list<ShipmentSpec>,
 *     refund?: bool,
 *     meta?: array<string, mixed>
 * }
 */
class DemoOrderBuilder
{
    /** country => [shipping cost, free from] in cents */
    public const SHIPPING = [
        'DE' => [495, 5000],
        'AT' => [990, 8000],
        'CH' => [1490, null],
    ];

    public const PAYMENT_DRIVERS = ['paypal', 'card', 'invoice', 'prepayment'];

    private Currency $currency;

    private Channel $channel;

    /** @var array<string, Country> */
    private array $countries = [];

    /** @var array<string, array<int, array{percentage: float, identifier: string, description: string}>> country => tax class id => rate */
    private array $rates = [];

    private int $standardTaxClassId;

    public function __construct(private readonly Randomizer $randomizer)
    {
        $this->currency = Currency::query()->where('code', 'EUR')->firstOrFail();
        $this->channel = Channel::query()->where('default', true)->firstOrFail();
        $this->standardTaxClassId = (int) TaxClass::query()->where('default', true)->value('id');

        foreach (TaxZone::query()->with(['countries.country', 'taxRates.taxRateAmounts'])->get() as $zone) {
            /** @var TaxZoneCountry $zoneCountry */
            foreach ($zone->countries as $zoneCountry) {
                /** @var Country $country */
                $country = $zoneCountry->country;
                $this->countries[$country->iso2] = $country;

                /** @var TaxRate $rate */
                foreach ($zone->taxRates as $rate) {
                    /** @var TaxRateAmount $amount */
                    foreach ($rate->taxRateAmounts as $amount) {
                        $this->rates[$country->iso2][(int) $amount->tax_class_id] = [
                            'percentage' => (float) $amount->percentage,
                            'identifier' => 'tax_rate_'.$rate->id.'_'.$amount->tax_class_id,
                            'description' => sprintf('%s %s %%', $rate->name, rtrim(rtrim(number_format((float) $amount->percentage, 1, ',', ''), '0'), ',')),
                        ];
                    }
                }
            }
        }
    }

    /**
     * @param  OrderSpec  $spec
     */
    public function build(array $spec): Order
    {
        $shippingAddress = $spec['shipping_address'] ?? $spec['contact']['address'];
        $country = $shippingAddress['country'];

        if (! isset($this->rates[$country])) {
            throw new InvalidArgumentException("No tax zone for country [{$country}].");
        }

        $placedAt = $spec['placed_at'];

        $order = new Order;
        $order->forceFill([
            'channel_id' => $this->channel->id,
            'user_id' => $spec['user_id'],
            'customer_id' => $spec['customer']?->id,
            'new_customer' => false,
            'status' => $spec['status'],
            'reference' => $spec['reference'],
            'currency_code' => $this->currency->code,
            'exchange_rate' => 1,
            'placed_at' => $placedAt,
            'sub_total' => 0,
            'discount_total' => 0,
            'shipping_total' => 0,
            'tax_total' => 0,
            'total' => 0,
            'tax_breakdown' => new TaxBreakdown,
            'meta' => ['payment_method' => $spec['payment'], 'demo' => true, ...($spec['meta'] ?? [])],
            'created_at' => $placedAt,
            'updated_at' => $placedAt,
        ]);
        $order->save();

        $taxByRate = [];
        $productSubTotal = 0;
        $productGross = 0;
        $lineIdsBySku = [];

        foreach ($spec['lines'] as $line) {
            $variant = $line['variant'];
            $quantity = $line['quantity'];
            $grossDe = $this->grossPrice($variant);
            $rate = $this->rates[$country][(int) $variant->tax_class_id];

            [$subTotal, $tax] = $this->split($country, $grossDe * $quantity, (int) $variant->tax_class_id);
            $productSubTotal += $subTotal;
            $productGross += $subTotal + $tax;
            $taxByRate[$rate['identifier']] = ($taxByRate[$rate['identifier']] ?? 0) + $tax;

            $product = $variant->product;
            $orderLine = $order->lines()->create([
                'purchasable_type' => $variant->getMorphClass(),
                'purchasable_id' => $variant->id,
                'type' => 'physical',
                'description' => $product instanceof Product ? (string) $product->translateAttribute('name', 'de') : (string) $variant->sku,
                'option' => $variant->getOption(),
                'identifier' => (string) $variant->sku,
                'unit_price' => intdiv($subTotal, $quantity),
                'unit_quantity' => 1,
                'quantity' => $quantity,
                'sub_total' => $subTotal,
                'discount_total' => 0,
                'tax_breakdown' => $this->breakdown($country, (int) $variant->tax_class_id, $tax),
                'tax_total' => $tax,
                'total' => $subTotal + $tax,
                'created_at' => $placedAt,
                'updated_at' => $placedAt,
            ]);
            $lineIdsBySku[(string) $variant->sku] = (int) $orderLine->getKey();
        }

        // Shipping line: free above the threshold of the destination country.
        [$shippingCost, $freeFrom] = self::SHIPPING[$country];
        $shippingGross = ($freeFrom !== null && $productGross >= $freeFrom) ? 0 : $shippingCost;
        [$shippingSubTotal, $shippingTax] = $country === 'CH'
            ? [$shippingGross, 0]
            : $this->split($country, $shippingGross, $this->standardTaxClassId, alreadyLocal: true);

        $standardRate = $this->rates[$country][$this->standardTaxClassId];
        $taxByRate[$standardRate['identifier']] = ($taxByRate[$standardRate['identifier']] ?? 0) + $shippingTax;

        $order->lines()->create([
            'purchasable_type' => null,
            'purchasable_id' => null,
            'type' => 'shipping',
            'description' => 'DHL Paket',
            'identifier' => 'dhl-standard',
            'unit_price' => $shippingSubTotal,
            'unit_quantity' => 1,
            'quantity' => 1,
            'sub_total' => $shippingSubTotal,
            'discount_total' => 0,
            'tax_breakdown' => $this->breakdown($country, $this->standardTaxClassId, $shippingTax),
            'tax_total' => $shippingTax,
            'total' => $shippingSubTotal + $shippingTax,
            'created_at' => $placedAt,
            'updated_at' => $placedAt,
        ]);

        $taxTotal = array_sum($taxByRate);
        $total = $productSubTotal + $shippingSubTotal + $taxTotal;

        $order->forceFill([
            'sub_total' => $productSubTotal,
            'shipping_total' => $shippingSubTotal,
            'tax_total' => $taxTotal,
            'total' => $total,
            'tax_breakdown' => $this->orderBreakdown($country, $taxByRate),
            'shipping_breakdown' => new ShippingBreakdown(collect([
                new ShippingBreakdownItem('DHL Paket', 'dhl-standard', new Price($shippingSubTotal, $this->currency)),
            ])),
        ])->save();

        $this->addresses($order, $spec['contact'], $shippingAddress);
        $this->transactions($order, $spec, $total);
        $this->shipments($order, $spec['shipments'] ?? [], $lineIdsBySku);

        return $order;
    }

    /**
     * A tracking number not used yet: prefix + digits up to 12 characters.
     */
    public function trackingNumber(): string
    {
        $prefix = (string) config('demo.tracking_prefix', '0099');

        do {
            $number = $prefix.$this->randomizer->getBytesFromString('0123456789', 12 - strlen($prefix));
        } while (Shipment::query()->where('tracking_number', $number)->exists());

        return $number;
    }

    private function grossPrice(ProductVariant $variant): int
    {
        $price = $variant->prices()
            ->where('currency_id', $this->currency->id)
            ->whereNull('customer_group_id')
            ->where('min_quantity', 1)
            ->firstOrFail();

        return (int) $price->getRawOriginal('price');
    }

    /**
     * Split a German gross amount into [net, tax] for the destination country.
     *
     * @return array{0: int, 1: int}
     */
    private function split(string $country, int $grossDe, int $taxClassId, bool $alreadyLocal = false): array
    {
        $deRate = $this->rates['DE'][$taxClassId]['percentage'];
        $localRate = $this->rates[$country][$taxClassId]['percentage'];

        if ($localRate == 0.0) {
            // Export: German net price, no VAT.
            $net = $alreadyLocal ? $grossDe : (int) round($grossDe / (1 + $deRate / 100));

            return [$net, 0];
        }

        $net = (int) round($grossDe / (1 + $localRate / 100));

        return [$net, $grossDe - $net];
    }

    private function breakdown(string $country, int $taxClassId, int $tax): TaxBreakdown
    {
        $rate = $this->rates[$country][$taxClassId];
        $breakdown = new TaxBreakdown;
        $breakdown->addAmount(new TaxBreakdownAmount(
            price: new Price($tax, $this->currency),
            identifier: $rate['identifier'],
            description: $rate['description'],
            percentage: $rate['percentage'],
        ));

        return $breakdown;
    }

    /**
     * @param  array<string, int>  $taxByRate
     */
    private function orderBreakdown(string $country, array $taxByRate): TaxBreakdown
    {
        $breakdown = new TaxBreakdown;

        foreach ($this->rates[$country] as $rate) {
            if (! isset($taxByRate[$rate['identifier']])) {
                continue;
            }
            $breakdown->addAmount(new TaxBreakdownAmount(
                price: new Price($taxByRate[$rate['identifier']], $this->currency),
                identifier: $rate['identifier'],
                description: $rate['description'],
                percentage: $rate['percentage'],
            ));
        }

        return $breakdown;
    }

    /**
     * @param  Contact  $contact
     * @param  Address  $shippingAddress
     */
    private function addresses(Order $order, array $contact, array $shippingAddress): void
    {
        foreach (['billing' => $contact['address'], 'shipping' => $shippingAddress] as $type => $address) {
            $order->addresses()->create([
                'type' => $type,
                'title' => $contact['title'] ?? null,
                'first_name' => $contact['first_name'],
                'last_name' => $contact['last_name'],
                'line_one' => $address['line_one'],
                'line_two' => $address['line_two'] ?? null,
                'postcode' => $address['postcode'],
                'city' => $address['city'],
                'country_id' => $this->countries[$address['country']]->id,
                'contact_email' => $contact['email'],
                'contact_phone' => $contact['phone'] ?? null,
                'shipping_option' => $type === 'shipping' ? 'dhl-standard' : null,
            ]);
        }
    }

    /**
     * Payment records: intent while unpaid, authorised or cancelled before
     * payment; capture when paid; refund for returned orders.
     *
     * @param  OrderSpec  $spec
     */
    private function transactions(Order $order, array $spec, int $total): void
    {
        $payment = $spec['payment'];
        $status = $spec['status'];
        $placedAt = $spec['placed_at'];

        $unpaid = $status === 'awaiting-payment' || ($status === 'cancelled' && $payment === 'prepayment');
        $card = $payment === 'card' ? ['card_type' => 'visa', 'last_four' => '4242'] : [];

        if ($unpaid) {
            if ($payment !== 'prepayment') {
                $order->transactions()->create([
                    'type' => 'intent', 'success' => true, 'driver' => $payment, 'amount' => $total,
                    'reference' => 'DEMO-'.$order->reference.'-I', 'status' => 'pending', ...$card,
                    'created_at' => $placedAt, 'updated_at' => $placedAt,
                ]);
            }

            return;
        }

        if ($status === 'cancelled') {
            $order->transactions()->create([
                'type' => 'intent', 'success' => true, 'driver' => $payment, 'amount' => $total,
                'reference' => 'DEMO-'.$order->reference.'-I', 'status' => 'voided', ...$card,
                'created_at' => $placedAt, 'updated_at' => $placedAt,
            ]);

            return;
        }

        // PayPal and card are only authorised at checkout and charged on dispatch (help page "Zahlung").
        if ($status === 'processing' && in_array($payment, ['paypal', 'card'], true)) {
            $order->transactions()->create([
                'type' => 'intent', 'success' => true, 'driver' => $payment, 'amount' => $total,
                'reference' => 'DEMO-'.$order->reference.'-I', 'status' => 'authorized', ...$card,
                'created_at' => $placedAt, 'updated_at' => $placedAt,
            ]);

            return;
        }

        $capture = $order->transactions()->create([
            'type' => 'capture', 'success' => true, 'driver' => $payment, 'amount' => $total,
            'reference' => 'DEMO-'.$order->reference.'-C', 'status' => 'settled', ...$card,
            'captured_at' => $placedAt, 'created_at' => $placedAt, 'updated_at' => $placedAt,
        ]);

        if (($spec['refund'] ?? false) || $status === 'returned') {
            $refundedAt = $placedAt->copy()->addDays(14)->min(now());
            $order->transactions()->create([
                'type' => 'refund', 'success' => true, 'driver' => $payment, 'amount' => $total,
                'reference' => 'DEMO-'.$order->reference.'-R', 'status' => 'refunded', ...$card,
                'parent_transaction_id' => $capture->getKey(),
                'created_at' => $refundedAt, 'updated_at' => $refundedAt,
            ]);
        }
    }

    /**
     * @param  list<ShipmentSpec>  $shipments
     * @param  array<string, int>  $lineIdsBySku
     */
    private function shipments(Order $order, array $shipments, array $lineIdsBySku): void
    {
        foreach ($shipments as $shipment) {
            $lineIds = array_map(
                fn (string $sku) => $lineIdsBySku[$sku] ?? throw new InvalidArgumentException("Shipment line [{$sku}] is not part of order [{$order->reference}]."),
                $shipment['lines'],
            );

            Shipment::query()->create([
                'order_id' => $order->id,
                'carrier' => 'dhl',
                'tracking_number' => $this->trackingNumber(),
                'status' => $shipment['status'],
                'scenario' => $shipment['scenario'],
                'shipped_at' => $shipment['shipped_at'],
                'delivered_at' => $shipment['delivered_at'] ?? null,
                'meta' => ['order_line_ids' => $lineIds, ...($shipment['meta'] ?? [])],
            ]);
        }
    }
}
