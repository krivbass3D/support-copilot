<?php

namespace Database\Seeders\Shop;

use App\Models\Shipment;
use App\Shop\Orders\DemoOrderBuilder;
use App\Shop\Orders\DemoRandom;
use App\Shop\Orders\OrderReferenceGenerator;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Lunar\Models\Customer;
use Lunar\Models\ProductVariant;

/**
 * Demo orders: the hand-written edge cases from scenarios.json plus
 * generated orders (fixed seed, dates relative to today).
 * Replaces all existing orders. Requires CustomerSeeder and CatalogSeeder.
 *
 * @phpstan-import-type OrderSpec from DemoOrderBuilder
 * @phpstan-import-type ShipmentSpec from DemoOrderBuilder
 * @phpstan-import-type Contact from DemoOrderBuilder
 */
class OrderSeeder extends Seeder
{
    /** Status => [min, max] days ago the order was placed. */
    private const PLACED_DAYS = [
        'delivered' => [8, 120],
        'dispatched' => [1, 4],
        'processing' => [0, 2],
        'partially-dispatched' => [3, 10],
        'awaiting-payment' => [0, 6],
        'cancelled' => [3, 120],
        'returned' => [20, 120],
    ];

    /** Transit days by destination country. */
    private const TRANSIT_DAYS = ['DE' => 2, 'AT' => 4, 'CH' => 5];

    private DemoRandom $random;

    private DemoOrderBuilder $builder;

    /** @var Collection<string, ProductVariant> */
    private Collection $variants;

    public function run(): void
    {
        self::clear();

        $scenarios = json_decode((string) file_get_contents(config('demo.scenarios')), true, flags: JSON_THROW_ON_ERROR);
        $this->random = new DemoRandom((int) config('demo.seed') + 1);
        $this->builder = new DemoOrderBuilder($this->random->randomizer);
        $this->variants = ProductVariant::query()->with(['product', 'values'])->get()->keyBy('sku');

        DB::transaction(function () use ($scenarios) {
            foreach ($scenarios['orders'] as $order) {
                $this->builder->build($this->scenarioSpec($order));
            }

            $this->generate($scenarios['generated']);
        });

        $this->command?->info(sprintf(
            'Orders: %d, shipments: %d.',
            DB::table('lunar_orders')->count(),
            Shipment::query()->count(),
        ));
    }

    /**
     * Remove all orders with their lines, addresses, transactions and shipments.
     */
    public static function clear(): void
    {
        DB::table('shipments')->delete();
        DB::table('lunar_transactions')->delete();
        DB::table('lunar_order_lines')->delete();
        DB::table('lunar_order_addresses')->delete();
        DB::table('lunar_orders')->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return OrderSpec
     */
    private function scenarioSpec(array $data): array
    {
        if (is_string($data['customer'])) {
            $customer = Customer::query()->where('meta->demo_key', $data['customer'])->firstOrFail();
            $contact = $this->contactOf($customer);
        } else {
            $customer = null;
            $contact = $data['customer'];
        }

        $shippingAddress = isset($data['packstation'])
            ? [...$data['packstation'], 'country' => $contact['address']['country']]
            : null;

        return [
            'reference' => $data['reference'],
            'customer' => $customer,
            'user_id' => $customer?->users()->value('users.id'),
            'contact' => $contact,
            'shipping_address' => $shippingAddress,
            'status' => $data['status'],
            'placed_at' => $this->daysAgo($data['placed_days_ago'], 10),
            'payment' => $data['payment'],
            'lines' => array_map(fn (array $line) => [
                'variant' => $this->variant($line['sku']),
                'quantity' => $line['quantity'],
            ], $data['lines']),
            'shipments' => array_map(fn (array $shipment) => [
                'lines' => $shipment['lines'],
                'scenario' => $shipment['scenario'],
                'status' => $shipment['status'],
                'shipped_at' => $this->daysAgo($shipment['shipped_days_ago'], 16),
                'delivered_at' => isset($shipment['delivered_days_ago']) ? $this->daysAgo($shipment['delivered_days_ago'], 11) : null,
                'meta' => $shipment['meta'] ?? [],
            ], $data['shipments'] ?? []),
            'refund' => $data['refund'] ?? false,
            'meta' => ['case' => $data['case'], ...($data['meta'] ?? [])],
        ];
    }

    /**
     * @param  array{orders: int, guest_share: float, statuses: array<string, int>, payments: array<string, int>}  $config
     */
    private function generate(array $config): void
    {
        $customers = Customer::query()->whereNotNull('meta->generated')->with('users')->get()->values();
        $guestFaker = FakerFactory::create('de_DE');
        $guestFaker->seed((int) config('demo.seed') + 2);

        $inStock = $this->variants->filter(fn (ProductVariant $v) => $v->stock > 0)->values()->all();
        $notInStock = $this->variants->filter(fn (ProductVariant $v) => $v->stock === 0 && $v->purchasable !== 'in_stock')->values()->all();
        $references = new OrderReferenceGenerator;

        for ($i = 1; $i <= $config['orders']; $i++) {
            $status = $this->random->weighted($config['statuses']);

            if ($this->random->chance($config['guest_share'])) {
                $customer = null;
                $country = $this->random->weighted(['DE' => 70, 'AT' => 20, 'CH' => 10]);
                $contact = CustomerSeeder::fakeContact($guestFaker, $country, 1000 + $i);
            } else {
                /** @var Customer $customer */
                $customer = $this->random->pick($customers->all());
                $contact = $this->contactOf($customer);
            }
            $country = $contact['address']['country'];

            $payment = match ($status) {
                'awaiting-payment' => 'prepayment',
                default => $this->random->weighted($country === 'CH'
                    ? array_diff_key($config['payments'], ['invoice' => 0])
                    : $config['payments']),
            };

            [$minDays, $maxDays] = self::PLACED_DAYS[$status];
            $placedDaysAgo = $this->random->int($minDays, $maxDays);

            // 1–3 different in-stock items; partial deliveries add one item that is not in stock.
            $lines = [];
            $count = $this->random->int(1, 3);
            while (count($lines) < $count) {
                $variant = $this->random->pick($inStock);
                $lines[(string) $variant->sku] = ['variant' => $variant, 'quantity' => $this->random->chance(0.1) ? 2 : 1];
            }
            $shippedSkus = array_keys($lines);
            if ($status === 'partially-dispatched') {
                $variant = $this->random->pick($notInStock);
                $lines[(string) $variant->sku] = ['variant' => $variant, 'quantity' => 1];
            }

            $this->builder->build([
                'reference' => $references->unique($this->random->randomizer),
                'customer' => $customer,
                'user_id' => $customer?->users->first()?->id,
                'contact' => $contact,
                'status' => $status,
                'placed_at' => $this->daysAgo($placedDaysAgo, $this->random->int(7, 22)),
                'payment' => $payment,
                'lines' => array_values($lines),
                'shipments' => $this->generatedShipments($status, $placedDaysAgo, $country, $shippedSkus),
                'refund' => $status === 'returned',
            ]);
        }
    }

    /**
     * @param  list<string>  $skus
     * @return list<ShipmentSpec>
     */
    private function generatedShipments(string $status, int $placedDaysAgo, string $country, array $skus): array
    {
        $shippedDaysAgo = max(0, $placedDaysAgo - 1);
        $deliveredDaysAgo = $shippedDaysAgo - self::TRANSIT_DAYS[$country];
        $outbound = [
            'lines' => $skus,
            'scenario' => 'on_time',
            'status' => $deliveredDaysAgo >= 0 ? Shipment::STATUS_DELIVERED : Shipment::STATUS_IN_TRANSIT,
            'shipped_at' => $this->daysAgo($shippedDaysAgo, 16),
            'delivered_at' => $deliveredDaysAgo >= 0 ? $this->daysAgo($deliveredDaysAgo, 11) : null,
        ];

        return match ($status) {
            'dispatched' => [[...$outbound, 'status' => Shipment::STATUS_IN_TRANSIT, 'delivered_at' => null]],
            'delivered', 'partially-dispatched' => [$outbound],
            'returned' => [$outbound, [
                'lines' => $skus,
                'scenario' => 'return',
                'status' => Shipment::STATUS_DELIVERED,
                'shipped_at' => $this->daysAgo(max(0, $deliveredDaysAgo - 5), 16),
                'delivered_at' => $this->daysAgo(max(0, $deliveredDaysAgo - 7), 11),
                'meta' => ['direction' => 'return'],
            ]],
            default => [],
        };
    }

    /**
     * @return Contact
     */
    private function contactOf(Customer $customer): array
    {
        $address = $customer->addresses()->with('country')->firstOrFail();

        return [
            'title' => $customer->title,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'email' => (string) $address->contact_email,
            'phone' => $address->contact_phone,
            'address' => [
                'line_one' => $address->line_one,
                'postcode' => (string) $address->postcode,
                'city' => $address->city,
                'country' => (string) $address->country?->iso2,
            ],
        ];
    }

    private function variant(string $sku): ProductVariant
    {
        return $this->variants->get($sku) ?? throw new InvalidArgumentException("Unknown SKU [{$sku}] in scenarios.json.");
    }

    /**
     * A moment N days ago at the given hour, never in the future.
     */
    private function daysAgo(int $days, int $hour): Carbon
    {
        return now()->subDays($days)->setTime($hour, 15)->min(now()->subMinutes(30));
    }
}
