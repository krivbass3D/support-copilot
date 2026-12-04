<?php

use Database\Seeders\Shop\ShopSettingsSeeder;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Currency;
use Lunar\Models\Language;
use Lunar\Models\TaxClass;
use Lunar\Models\TaxZone;

/**
 * @return array<string, float>
 */
function taxPercentages(string $zoneName, TaxClass $taxClass): array
{
    $zone = TaxZone::query()->where('name', $zoneName)->firstOrFail();

    return $zone->taxRates()->with('taxRateAmounts')->get()
        ->flatMap->taxRateAmounts
        ->where('tax_class_id', $taxClass->id)
        ->mapWithKeys(fn ($amount) => [$zone->name => (float) $amount->percentage])
        ->all();
}

it('sets German as default language with English as second', function () {
    $this->seed(ShopSettingsSeeder::class);

    expect(Language::query()->where('default', true)->value('code'))->toBe('de')
        ->and(Language::query()->pluck('code')->sort()->values()->all())->toBe(['de', 'en']);
});

it('uses EUR as the only currency', function () {
    Currency::query()->create([
        'code' => 'USD', 'name' => 'US Dollar', 'exchange_rate' => 1,
        'decimal_places' => 2, 'enabled' => true, 'default' => true,
    ]);

    $this->seed(ShopSettingsSeeder::class);

    expect(Currency::query()->pluck('code')->all())->toBe(['EUR'])
        ->and(Currency::getDefault()?->code)->toBe('EUR');
});

it('creates tax classes and DACH tax zones with correct rates', function () {
    $this->seed(ShopSettingsSeeder::class);

    $standard = TaxClass::query()->where('name', ShopSettingsSeeder::TAX_CLASS_STANDARD)->firstOrFail();
    $reduced = TaxClass::query()->where('name', ShopSettingsSeeder::TAX_CLASS_REDUCED)->firstOrFail();

    expect($standard->default)->toBeTrue()
        ->and($reduced->default)->toBeFalse()
        ->and(taxPercentages('Deutschland', $standard))->toBe(['Deutschland' => 19.0])
        ->and(taxPercentages('Deutschland', $reduced))->toBe(['Deutschland' => 7.0])
        ->and(taxPercentages('Österreich', $standard))->toBe(['Österreich' => 20.0])
        ->and(taxPercentages('Österreich', $reduced))->toBe(['Österreich' => 10.0])
        ->and(taxPercentages('Schweiz (Export)', $standard))->toBe(['Schweiz (Export)' => 0.0])
        ->and(TaxZone::getDefault()?->name)->toBe('Deutschland');
});

it('creates the category collection group', function () {
    $this->seed(ShopSettingsSeeder::class);

    expect(CollectionGroup::query()->where('handle', ShopSettingsSeeder::COLLECTION_GROUP)->exists())->toBeTrue();
});

it('is idempotent', function () {
    $this->seed(ShopSettingsSeeder::class);
    $this->seed(ShopSettingsSeeder::class);

    expect(Language::query()->count())->toBe(2)
        ->and(TaxClass::query()->count())->toBe(2)
        ->and(TaxZone::query()->count())->toBe(3)
        ->and(TaxZone::query()->withCount('taxRates')->get()->pluck('tax_rates_count')->all())->toBe([1, 1, 1]);
});
