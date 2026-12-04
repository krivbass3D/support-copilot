<?php

use App\Models\Shipment;
use App\Models\User;
use App\Shop\Orders\OrderReferenceGenerator;
use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\CustomerSeeder;
use Database\Seeders\Shop\OrderSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Illuminate\Support\Facades\Hash;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Customer;
use Lunar\Models\Order;

beforeEach(function () {
    $this->seed([ShopSettingsSeeder::class, CatalogSeeder::class, CustomerSeeder::class, OrderSeeder::class]);
});

function order(string $reference): Order
{
    return Order::query()->where('reference', $reference)->firstOrFail();
}

function shippingCountry(Order $order): string
{
    return (string) $order->shippingAddress?->country?->iso2;
}

it('creates customers and orders in all seven statuses', function () {
    $statuses = array_keys(config('lunar.orders.statuses'));

    expect(Customer::query()->count())->toBe(30)
        ->and(User::query()->count())->toBe(30)
        ->and(Order::query()->count())->toBe(150)
        ->and(Order::query()->distinct()->pluck('status')->sort()->values()->all())->toBe(collect($statuses)->sort()->values()->all())
        ->and(Order::query()->whereNull('customer_id')->count())->toBeGreaterThan(15);

    foreach (Order::query()->pluck('reference') as $reference) {
        expect($reference)->toMatch(OrderReferenceGenerator::PATTERN);
    }
});

it('creates the hand-written edge cases', function () {
    $anna = Customer::query()->where('meta->demo_key', 'anna')->firstOrFail();

    expect(order('WH-DE4AY8')->status)->toBe('dispatched')
        ->and(order('WH-DE4AY8')->customer_id)->toBe($anna->id)
        ->and(Shipment::query()->where('order_id', order('WH-VERST9')->id)->value('scenario'))->toBe(Shipment::SCENARIO_LOST)
        ->and(order('WH-TE2RYP')->status)->toBe('partially-dispatched')
        ->and(Shipment::query()->where('order_id', order('WH-RETWEG')->id)->count())->toBe(2)
        ->and(order('WH-ERSTAT')->refunds()->count())->toBe(1)
        ->and(order('WH-VKSTRN')->customer_id)->toBeNull()
        ->and(order('WH-VKSTRN')->meta['cancel_reason'])->toBe('prepayment_not_received')
        ->and(order('WH-PACK57')->shippingAddress?->line_one)->toBe('Packstation 123')
        ->and(shippingCountry(order('WH-SCHWZ5')))->toBe('CH');
});

it('calculates totals, VAT and shipping per country', function () {
    foreach (Order::query()->with('lines')->get() as $order) {
        expect($order->total->value)->toBe($order->lines->sum(fn ($line) => $line->total->value))
            ->and($order->sub_total->value + $order->shipping_total->value + $order->tax_total->value)->toBe($order->total->value);
    }

    // DE: 54.99 incl. 19 % VAT, free shipping from 50 EUR.
    $de = order('WH-DE4AY8');
    expect($de->total->value)->toBe(5499)
        ->and($de->shipping_total->value)->toBe(0)
        ->and($de->tax_total->value)->toBe(5499 - (int) round(5499 / 1.19));

    // AT: 11.99 + 10.99 + 9.90 shipping (below 80 EUR), Austrian VAT 20 %.
    $at = order('WH-GRUBR7');
    expect($at->total->value)->toBe(1199 + 1099 + 990)
        ->and(collect($at->tax_breakdown->amounts)->first()->percentage)->toEqual(20);

    // AT with a book: 20 % and 10 % VAT.
    expect(collect(order('WH-GRUBR3')->tax_breakdown->amounts)->pluck('percentage')->sort()->values()->all())->toEqual([10, 20]);

    // CH: German net price, no VAT, 14.90 shipping.
    $ch = order('WH-SCHWZ5');
    expect($ch->tax_total->value)->toBe(0)
        ->and($ch->shipping_total->value)->toBe(1490)
        ->and($ch->sub_total->value)->toBe((int) round(7499 / 1.19));
});

it('lets only the demo customers log in', function () {
    $anna = User::query()->where('email', 'anna.becker@kunden.example')->firstOrFail();
    $generated = Customer::query()->whereNotNull('meta->generated')->firstOrFail()->users()->firstOrFail();

    expect(Hash::check(config('demo.customer_password'), $anna->password))->toBeTrue()
        ->and(Hash::check(config('demo.customer_password'), $generated->password))->toBeFalse();
});

it('produces the same orders on every run', function () {
    $before = Order::query()->orderBy('reference')->pluck('total', 'reference')->map(fn ($total) => $total->value)->all();

    $this->seed(OrderSeeder::class);

    $after = Order::query()->orderBy('reference')->pluck('total', 'reference')->map(fn ($total) => $total->value)->all();

    expect($after)->toBe($before);
});

it('renders orders and customers in the admin panel', function () {
    $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');

    $this->get('/lunar/orders')->assertOk();
    $this->get('/lunar/orders/'.order('WH-GRUBR3')->id)->assertOk()->assertSee('WH-GRUBR3');
    $this->get('/lunar/customers')->assertOk();
});
