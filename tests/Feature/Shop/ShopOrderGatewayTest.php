<?php

use App\Models\User;
use App\Shop\Orders\DemoDhlTracking;
use App\Shop\Orders\ShopOrderGateway;
use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\CustomerSeeder;
use Database\Seeders\Shop\OrderSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Orders\TrackingEvent;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;

beforeEach(function () {
    $this->seed([ShopSettingsSeeder::class, CatalogSeeder::class, CustomerSeeder::class, OrderSeeder::class]);
    $this->gateway = app(OrderGateway::class);
    $this->anna = CustomerContext::user((int) User::query()->where('email', 'anna.becker@kunden.example')->value('id'));
    $this->lukas = CustomerContext::user((int) User::query()->where('email', 'lukas.gruber@kunden.example')->value('id'));
});

it('is bound in the container', function () {
    expect(app(OrderGateway::class))->toBeInstanceOf(ShopOrderGateway::class)
        ->and(app(TrackingProvider::class))->toBeInstanceOf(DemoDhlTracking::class);
});

it('shows signed-in customers only their own orders', function () {
    $order = $this->gateway->find('wh de4ay8', $this->anna, 'de');

    expect($order)->toBeInstanceOf(OrderSummary::class)
        ->and($order->reference)->toBe('WH-DE4AY8')
        ->and($order->status)->toBe('dispatched')
        ->and($order->shipments)->toHaveCount(1)
        ->and($order->url)->toStartWith('/de/')
        ->and($this->gateway->find('WH-DE4AY8', $this->lukas, 'de'))->toBeNull()
        ->and($this->gateway->find('WH-DE4AY8', CustomerContext::anonymous(), 'de'))->toBeNull()
        ->and($this->gateway->find('WH-ZZZZZZ', $this->anna, 'de'))->toBeNull();

    $recent = $this->gateway->recent($this->anna, 5, 'de');
    expect($recent)->toHaveCount(5)
        ->and(collect($recent)->pluck('reference')->contains('WH-GRUBR3'))->toBeFalse()
        ->and($this->gateway->recent(CustomerContext::guestOrder('WH-DE4AY8'), 5, 'de'))->toBe([]);

    // No personal data goes to the model.
    $json = (string) json_encode($order->toArray());
    expect($json)->not->toContain('@')->not->toContain('Köln')->not->toContain('Becker');
});

it('verifies guests by order number and e-mail and limits them to that order', function () {
    expect($this->gateway->verifyGuest('WH-SCHWZ5', 'Nina.Keller@kunden.example'))->toBe('WH-SCHWZ5')
        ->and($this->gateway->verifyGuest('WH-SCHWZ5', 'anna.becker@kunden.example'))->toBeNull()
        ->and($this->gateway->verifyGuest('WH-XXXXXX', 'nina.keller@kunden.example'))->toBeNull();

    $guest = CustomerContext::guestOrder('WH-SCHWZ5');

    expect($this->gateway->find('WH-SCHWZ5', $guest, 'en')?->url)->toBe('/en/order-status')
        ->and($this->gateway->find('WH-DE4AY8', $guest, 'de'))->toBeNull()
        ->and($this->gateway->referencesIn('Wo ist wh-schwz5 und WH DE4AY8? WH-12'))->toBe(['WH-SCHWZ5', 'WH-DE4AY8']);
});

it('builds DHL mock events from the parcel scenario', function () {
    $tracking = app(TrackingProvider::class);
    $codes = fn (string $reference) => array_map(
        fn (TrackingEvent $event) => $event->code,
        $tracking->events($this->gateway->find($reference, $this->anna, 'de')->shipments[0]),
    );

    expect($codes('WH-DE4AY8'))->toBe(['picked_up', 'in_transit', 'delayed'])
        ->and($codes('WH-VERST9'))->toBe(['picked_up', 'in_transit', 'arrived', 'investigation'])
        ->and($codes('WH-NCHTDA'))->toBe(['picked_up', 'in_transit', 'out_for_delivery', 'delivered']);

    $return = $this->gateway->find('WH-RETWEG', $this->anna, 'de')->shipments;
    expect(collect($return)->pluck('direction')->all())->toBe(['outbound', 'return']);
});
