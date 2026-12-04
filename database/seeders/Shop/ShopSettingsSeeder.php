<?php

namespace Database\Seeders\Shop;

use Illuminate\Database\Seeder;
use Lunar\Models\Channel;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Country;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Models\TaxClass;
use Lunar\Models\TaxRate;
use Lunar\Models\TaxZone;

/**
 * Store-wide settings for the demo shop: languages, currency, taxes and
 * the collection group used for categories. Safe to run repeatedly.
 */
class ShopSettingsSeeder extends Seeder
{
    public const TAX_CLASS_STANDARD = 'Standard';

    public const TAX_CLASS_REDUCED = 'Ermäßigt';

    public const COLLECTION_GROUP = 'categories';

    /**
     * VAT percentages per country: [standard, reduced].
     * CH is an export from DE: no German VAT, Swiss VAT is due on import.
     *
     * @var array<string, array{name: string, standard: float, reduced: float, default: bool}>
     */
    private const TAX_ZONES = [
        'DE' => ['name' => 'Deutschland', 'standard' => 19.0, 'reduced' => 7.0, 'default' => true],
        'AT' => ['name' => 'Österreich', 'standard' => 20.0, 'reduced' => 10.0, 'default' => false],
        'CH' => ['name' => 'Schweiz (Export)', 'standard' => 0.0, 'reduced' => 0.0, 'default' => false],
    ];

    /**
     * Minimal country data, used only when the full address import
     * (lunar:import:address-data) has not been run, e.g. in tests.
     *
     * @var array<string, array<string, string>>
     */
    private const COUNTRIES = [
        'DE' => ['name' => 'Germany', 'iso3' => 'DEU', 'phonecode' => '49', 'capital' => 'Berlin', 'currency' => 'EUR', 'native' => 'Deutschland', 'emoji' => '🇩🇪', 'emoji_u' => 'U+1F1E9 U+1F1EA'],
        'AT' => ['name' => 'Austria', 'iso3' => 'AUT', 'phonecode' => '43', 'capital' => 'Vienna', 'currency' => 'EUR', 'native' => 'Österreich', 'emoji' => '🇦🇹', 'emoji_u' => 'U+1F1E6 U+1F1F9'],
        'CH' => ['name' => 'Switzerland', 'iso3' => 'CHE', 'phonecode' => '41', 'capital' => 'Bern', 'currency' => 'CHF', 'native' => 'Schweiz', 'emoji' => '🇨🇭', 'emoji_u' => 'U+1F1E8 U+1F1ED'],
    ];

    public function run(): void
    {
        $this->seedChannel();
        $this->seedLanguages();
        $this->seedCurrency();
        $this->seedCustomerGroup();
        $this->seedCollectionGroup();
        $this->seedTaxes();
    }

    private function seedChannel(): void
    {
        Channel::query()->firstOrCreate(
            ['handle' => 'webstore'],
            ['name' => 'Webstore', 'default' => true, 'url' => config('app.url')],
        );
    }

    private function seedLanguages(): void
    {
        Language::query()->updateOrCreate(['code' => 'de'], ['name' => 'Deutsch', 'default' => true]);
        Language::query()->updateOrCreate(['code' => 'en'], ['name' => 'English', 'default' => false]);
    }

    private function seedCurrency(): void
    {
        Currency::query()->updateOrCreate(['code' => 'EUR'], [
            'name' => 'Euro',
            'exchange_rate' => 1,
            'decimal_places' => 2,
            'enabled' => true,
            'default' => true,
        ]);

        // Remove the USD currency created by lunar:install, unless something uses it.
        Currency::query()
            ->where('code', '!=', 'EUR')
            ->whereDoesntHave('prices')
            ->get()
            ->each(fn (Currency $currency) => $currency->delete());
    }

    private function seedCustomerGroup(): void
    {
        CustomerGroup::query()->firstOrCreate(
            ['handle' => 'retail'],
            ['name' => 'Endkunden', 'default' => true],
        );
    }

    private function seedCollectionGroup(): void
    {
        CollectionGroup::query()->firstOrCreate(
            ['handle' => self::COLLECTION_GROUP],
            ['name' => 'Kategorien'],
        );

        // Drop the empty "main" group created by lunar:install.
        CollectionGroup::query()
            ->where('handle', 'main')
            ->whereDoesntHave('collections')
            ->delete();
    }

    private function seedTaxes(): void
    {
        $standard = $this->taxClass(self::TAX_CLASS_STANDARD, default: true);
        $reduced = $this->taxClass(self::TAX_CLASS_REDUCED, default: false);

        foreach (self::TAX_ZONES as $iso2 => $zoneData) {
            $zone = TaxZone::query()->updateOrCreate(['name' => $zoneData['name']], [
                'zone_type' => 'country',
                'price_display' => 'tax_inclusive',
                'active' => true,
                'default' => $zoneData['default'],
            ]);

            $zone->countries()->firstOrCreate(['country_id' => $this->country($iso2)->id]);

            /** @var TaxRate $rate */
            $rate = $zone->taxRates()->firstOrCreate(['name' => 'MwSt. '.$iso2], ['priority' => 1]);

            $rate->taxRateAmounts()->updateOrCreate(['tax_class_id' => $standard->id], ['percentage' => $zoneData['standard']]);
            $rate->taxRateAmounts()->updateOrCreate(['tax_class_id' => $reduced->id], ['percentage' => $zoneData['reduced']]);
        }

        // Drop the catch-all zone created by lunar:install; DE is the default now.
        TaxZone::query()
            ->whereNotIn('name', array_column(self::TAX_ZONES, 'name'))
            ->get()
            ->each(fn (TaxZone $zone) => $zone->delete());
    }

    private function taxClass(string $name, bool $default): TaxClass
    {
        $taxClass = TaxClass::query()->where('name', $name)->first();

        // Reuse the "Default Tax Class" from lunar:install as the standard class.
        if (! $taxClass && $default) {
            $taxClass = TaxClass::query()->where('default', true)->first();
        }

        $taxClass ??= new TaxClass;
        $taxClass->fill(['name' => $name, 'default' => $default])->save();

        return $taxClass;
    }

    private function country(string $iso2): Country
    {
        return Country::query()->firstOrCreate(['iso2' => $iso2], self::COUNTRIES[$iso2]);
    }
}
