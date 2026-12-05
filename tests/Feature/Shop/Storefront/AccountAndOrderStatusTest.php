<?php

use App\Livewire\Shop\LoginForm;
use App\Livewire\Shop\OrderLookupForm;
use App\Models\Shipment;
use App\Models\User;
use App\Shop\Orders\DemoOrderBuilder;
use App\Shop\Orders\OrderLookup;
use App\Shop\Support\LocalizedUrl;
use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Lunar\Models\Order;
use Lunar\Models\ProductVariant;
use Random\Engine\Mt19937;
use Random\Randomizer;

beforeEach(function () {
    $this->withoutVite();
    LocalizedUrl::flush();
    RateLimiter::clear('order-lookup:127.0.0.1');
    $this->seed([ShopSettingsSeeder::class, CatalogSeeder::class]);
});

function demoUser(string $email = 'anna.becker@kunden.example'): User
{
    return User::query()->forceCreate([
        'name' => 'Anna Becker',
        'email' => $email,
        'password' => 'demo1234',
    ]);
}

function dispatchedOrder(?User $user, string $reference = 'WH-TEST23', string $email = 'anna.becker@kunden.example'): Order
{
    $builder = new DemoOrderBuilder(new Randomizer(new Mt19937(1)));

    return $builder->build([
        'reference' => $reference,
        'customer' => null,
        'user_id' => $user?->id,
        'contact' => [
            'first_name' => 'Anna',
            'last_name' => 'Becker',
            'email' => $email,
            'address' => ['line_one' => 'Lindenstraße 14', 'postcode' => '50674', 'city' => 'Köln', 'country' => 'DE'],
        ],
        'status' => 'dispatched',
        'placed_at' => now()->subDays(3),
        'payment' => 'paypal',
        'lines' => [['variant' => ProductVariant::query()->where('sku', 'STR-002-DE')->firstOrFail(), 'quantity' => 1]],
        'shipments' => [[
            'lines' => ['STR-002-DE'],
            'scenario' => Shipment::SCENARIO_ON_TIME,
            'status' => Shipment::STATUS_IN_TRANSIT,
            'shipped_at' => now()->subDays(2),
        ]],
    ]);
}

it('sends guests from the account to the login page of their language', function () {
    $this->get('/de/konto')->assertRedirect('/de/anmelden');
    $this->get('/en/account')->assertRedirect('/en/login');
});

it('logs a customer in and out', function () {
    demoUser();

    $this->get('/de/anmelden')->assertOk()->assertSee('anna.becker@kunden.example');

    app()->setLocale('de');
    Livewire::test(LoginForm::class)
        ->set('email', 'anna.becker@kunden.example')
        ->set('password', 'falsch')
        ->call('login')
        ->assertHasErrors('email');

    Livewire::test(LoginForm::class)
        ->set('email', 'anna.becker@kunden.example')
        ->set('password', 'demo1234')
        ->call('login')
        ->assertRedirect('/de/konto');

    $this->assertAuthenticated();
    $this->post('/de/abmelden')->assertRedirect('/de');
    $this->assertGuest();
});

it('shows own orders with status, items and tracking number', function () {
    $user = demoUser();
    $order = dispatchedOrder($user);
    $tracking = Shipment::query()->where('order_id', $order->id)->value('tracking_number');

    $this->actingAs($user)->get('/de/konto')->assertOk()
        ->assertSee('WH-TEST23')
        ->assertSee('Versendet');

    $this->actingAs($user)->get('/de/konto/bestellungen/WH-TEST23')->assertOk()
        ->assertSee('Sternenschifffahrt')
        ->assertSee($tracking)
        ->assertSee('Lindenstraße 14')
        ->assertSee('PayPal');

    $this->actingAs($user)->get('/en/account/orders/WH-TEST23')->assertOk()->assertSee('Shipped')->assertSee('Starfaring');
});

it('hides orders of other customers', function () {
    dispatchedOrder(demoUser('lukas.gruber@kunden.example'), 'WH-ANDR22', 'lukas.gruber@kunden.example');

    $this->actingAs(demoUser())->get('/de/konto/bestellungen/WH-ANDR22')->assertNotFound();
});

it('finds a guest order only with the matching e-mail address', function () {
    $order = dispatchedOrder(null);
    $lookup = new OrderLookup;

    expect($lookup->find('wh-test23', 'Anna.Becker@kunden.example')?->id)->toBe($order->id)
        ->and($lookup->find('TEST23', 'anna.becker@kunden.example')?->id)->toBe($order->id)
        ->and($lookup->find('WH-TEST23', 'someone@kunden.example'))->toBeNull()
        ->and($lookup->find('WH-NXPE22', 'anna.becker@kunden.example'))->toBeNull()
        ->and(OrderLookup::normalizeReference('whwh2345'))->toBe('WH-WH2345')
        ->and(OrderLookup::normalizeReference('x'))->toBeNull();
});

it('shows the guest order status without the address and limits attempts', function () {
    dispatchedOrder(null);
    app()->setLocale('de');

    Livewire::test(OrderLookupForm::class)
        ->set('reference', 'WH-TEST23')
        ->set('email', 'anna.becker@kunden.example')
        ->call('lookup')
        ->assertHasNoErrors()
        ->assertSee('Versendet')
        ->assertSee('Sternenschifffahrt')
        ->assertDontSee('Lindenstraße 14');

    $wrong = Livewire::test(OrderLookupForm::class)->set('reference', 'WH-TEST23')->set('email', 'falsch@kunden.example');
    foreach (range(1, OrderLookupForm::MAX_ATTEMPTS) as $_) {
        $wrong->call('lookup')->assertHasErrors('reference')->assertSee('Wir konnten keine Bestellung');
    }

    $wrong->set('email', 'anna.becker@kunden.example')->call('lookup')
        ->assertHasErrors('reference')
        ->assertSee('Zu viele Versuche');
});
