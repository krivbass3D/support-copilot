<?php

use App\Shop\Knowledge\HelpKnowledgeSource;
use App\Shop\Knowledge\ProductKnowledgeSource;
use App\Shop\Support\LocalizedUrl;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Krivbass3d\SupportCopilot\Models\Chunk;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Order;

beforeEach(function () {
    config([
        'ai.providers.gemini.key' => null,
        'support-copilot.indexing.sources' => [HelpKnowledgeSource::class, ProductKnowledgeSource::class],
    ]);
    $this->seed(ShopSettingsSeeder::class);
    LocalizedUrl::flush();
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

it('updates the retrieval index for help pages and products', function () {
    $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

    expect(Chunk::query()->where('source', 'product')->count())->toBe(100)
        ->and(Chunk::query()->where('source', 'help')->where('locale', 'de')->count())->toBe(71);
});
