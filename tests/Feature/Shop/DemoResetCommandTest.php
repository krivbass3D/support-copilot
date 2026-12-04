<?php

use Database\Seeders\Shop\ShopSettingsSeeder;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Order;

beforeEach(function () {
    $this->seed(ShopSettingsSeeder::class);
});

it('refuses to run in production without --force', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:reset')->assertFailed();

    expect(Order::query()->count())->toBe(0);
});

it('restores catalog, customers and orders and keeps staff accounts', function () {
    $staff = Staff::factory()->create(['admin' => true]);

    $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();
    Order::query()->where('reference', 'WH-DE4AY8')->firstOrFail()->update(['status' => 'cancelled']);

    $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

    expect(Order::query()->count())->toBe(150)
        ->and(Order::query()->where('reference', 'WH-DE4AY8')->value('status'))->toBe('dispatched')
        ->and(Staff::query()->whereKey($staff->id)->exists())->toBeTrue();
});
