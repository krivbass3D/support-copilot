<?php

use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Brand;
use Lunar\Models\Collection;
use Lunar\Models\ProductVariant;

/**
 * Smoke test: the Lunar admin panel can render the imported catalog.
 */
beforeEach(function () {
    $this->seed([ShopSettingsSeeder::class, CatalogSeeder::class]);
    $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
});

it('renders catalog pages in the admin panel', function (string $page) {
    $product = ProductVariant::query()->where('sku', 'FAM-001-DE')->firstOrFail()->product;

    $url = strtr($page, [
        '{product}' => (string) $product->id,
        '{brand}' => (string) Brand::query()->firstOrFail()->id,
        '{collection}' => (string) Collection::query()->firstOrFail()->id,
    ]);

    $this->get($url)->assertOk();
})->with([
    'product list' => '/lunar/products',
    'product edit' => '/lunar/products/{product}/edit',
    'product variants' => '/lunar/products/{product}/variants',
    'product pricing' => '/lunar/products/{product}/pricing',
    'product urls' => '/lunar/products/{product}/urls',
    'brand edit' => '/lunar/brands/{brand}/edit',
    'collection edit' => '/lunar/collections/{collection}/edit',
    'tax zones' => '/lunar/taxes/tax-zones',
    'tax classes' => '/lunar/taxes/tax-classes',
]);
