<?php

use App\Shop\Catalog\CatalogImporter;
use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Lunar\Models\Collection;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Models\Url;

beforeEach(function () {
    $this->seed([ShopSettingsSeeder::class, CatalogSeeder::class]);
});

it('imports categories, products and variants', function () {
    expect(Collection::query()->count())->toBe(5)
        ->and(Product::query()->count())->toBe(50)
        ->and(ProductVariant::query()->count())->toBe(76);
});

it('stores German and English names and slugs', function () {
    $variant = ProductVariant::query()->where('sku', 'FAM-001-DE')->firstOrFail();
    $product = $variant->product;

    expect($product->translateAttribute('name', 'de'))->toBe('Mühlenbaumeister')
        ->and($product->translateAttribute('name', 'en'))->toBe('Mill Master Builder')
        ->and($product->urls()->pluck('slug')->sort()->values()->all())->toBe(['mill-master-builder', 'muehlenbaumeister']);
});

it('uses gross EUR prices with the right tax class', function () {
    $game = ProductVariant::query()->where('sku', 'FAM-002')->firstOrFail();
    $book = ProductVariant::query()->where('sku', 'BUC-002')->firstOrFail();
    $price = $game->prices()->firstOrFail();

    expect($price->price->value)->toBe(2499)
        ->and($price->compare_price->value)->toBe(2999)
        ->and($price->currency->code)->toBe('EUR')
        ->and($game->taxClass->name)->toBe(ShopSettingsSeeder::TAX_CLASS_STANDARD)
        ->and($book->taxClass->name)->toBe(ShopSettingsSeeder::TAX_CLASS_REDUCED);
});

it('links variants to option values', function () {
    $variant = ProductVariant::query()->where('sku', 'STR-001-DE-DLX')->firstOrFail();

    expect($variant->values->map(fn ($value) => $value->translate('name', 'de'))->sort()->values()->all())
        ->toBe(['Deluxe', 'Deutsch']);
});

it('marks pre-order variants with a future release date', function () {
    $variant = ProductVariant::query()->where('sku', 'STR-002-EN')->firstOrFail();

    expect($variant->purchasable)->toBe('always')
        ->and($variant->stock)->toBe(0)
        ->and($variant->attr('available_from'))->toBe(now()->addDays(60)->toDateString());
});

it('is idempotent', function () {
    $this->seed(CatalogSeeder::class);

    expect(Product::query()->count())->toBe(50)
        ->and(ProductVariant::query()->count())->toBe(76)
        ->and(Url::query()->where('element_type', Product::morphName())->count())->toBe(100);
});

it('generates valid and unique EAN-13 codes', function () {
    $eans = ProductVariant::query()->pluck('ean');

    expect($eans->unique())->toHaveCount(76);

    foreach ($eans as $ean) {
        $digits = array_map('intval', str_split($ean));
        $sum = 0;
        foreach ($digits as $index => $digit) {
            $sum += $digit * ($index % 2 === 0 ? 1 : 3);
        }

        expect($ean)->toMatch('/^2\d{12}$/')
            ->and($sum % 10)->toBe(0);
    }

    expect(CatalogImporter::ean('FAM-001-DE'))->toBe(CatalogImporter::ean('FAM-001-DE'));
});
