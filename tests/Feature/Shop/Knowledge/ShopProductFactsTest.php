<?php

use App\Shop\Catalog\CatalogQuery;
use App\Shop\Catalog\ProductView;
use App\Shop\Knowledge\ShopProductFacts;
use App\Shop\Support\LocalizedUrl;
use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Krivbass3d\SupportCopilot\Answering\ProductFacts;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

beforeEach(function () {
    $this->seed([ShopSettingsSeeder::class, CatalogSeeder::class]);
    LocalizedUrl::flush();
});

it('is the ProductFacts binding of the shop', function () {
    expect(app(ProductFacts::class))->toBeInstanceOf(ShopProductFacts::class);
});

it('returns the price and availability the product page shows', function () {
    $productId = (int) ProductVariant::query()->where('sku', 'FAM-001-DE')->value('product_id');
    $view = new ProductView(Product::query()->with(CatalogQuery::WITH)->findOrFail($productId));

    $facts = app(ShopProductFacts::class)->forProducts([$productId, 999999], 'de');

    expect($facts)->toHaveCount(1)
        ->and($facts[0]->productId)->toBe($productId)
        ->and($facts[0]->name)->toBe('Mühlenbaumeister')
        ->and($facts[0]->price)->toBe($view->formattedPrice())
        ->and($facts[0]->price)->toContain('€')
        ->and($facts[0]->availabilityStatus)->toBe($view->availability()->status)
        ->and($facts[0]->url)->toEndWith('/de/produkt/muehlenbaumeister');
});

it('uses the requested locale and restores the current one', function () {
    $productId = (int) ProductVariant::query()->where('sku', 'FAM-001-DE')->value('product_id');

    $facts = app(ShopProductFacts::class)->forProducts([$productId], 'en');

    expect($facts[0]->url)->toContain('/en/')
        ->and($facts[0]->price)->toStartWith('€')
        ->and(app()->getLocale())->toBe('de');
});
