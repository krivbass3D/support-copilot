<?php

use App\Livewire\Shop\CategoryPage;
use App\Livewire\Shop\SearchPage;
use App\Shop\Support\LocalizedUrl;
use App\Shop\Support\Money;
use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Livewire\Livewire;
use Lunar\Models\Brand;

beforeEach(function () {
    $this->withoutVite();
    LocalizedUrl::flush();
    $this->seed([ShopSettingsSeeder::class, CatalogSeeder::class]);
});

it('redirects the root URL by browser language', function () {
    $this->get('/', ['Accept-Language' => 'en-GB,en;q=0.9'])->assertRedirect('/en');
    $this->get('/', ['Accept-Language' => 'fr-FR'])->assertRedirect('/de');
});

it('renders the home page in both languages with hreflang links', function () {
    $this->get('/de')->assertOk()
        ->assertSee('<html lang="de">', false)
        ->assertSee('Demo-Shop – keine echten Bestellungen')
        ->assertSee('Strategiespiele')
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en').'">', false);

    $this->get('/en')->assertOk()
        ->assertSee('Demo shop – no real orders')
        ->assertSee('Strategy Games');
});

it('shows a category with its products and translated URLs', function () {
    $this->get('/de/kategorie/strategiespiele')->assertOk()
        ->assertSee('Sternenschifffahrt')
        ->assertSee('href="'.url('/en/category/strategy-games').'"', false);

    $this->get('/en/category/strategy-games')->assertOk()->assertSee('Starfaring');
    $this->get('/de/kategorie/gibt-es-nicht')->assertNotFound();
});

it('filters and sorts category products', function () {
    app()->setLocale('de');
    $component = Livewire::test(CategoryPage::class, ['slug' => 'strategiespiele']);
    $all = $component->viewData('products')->total();

    $expensive = $component->set('price', 'over-60')->viewData('products');
    expect($expensive->total())->toBeLessThan($all)->toBeGreaterThan(0);
    foreach ($expensive as $product) {
        expect($product->variants()->contains(fn ($variant) => $product::variantPrice($variant) >= 6000))->toBeTrue();
    }

    $byPrice = $component->set('price', '')->set('sort', 'price_asc')->viewData('products');
    $prices = collect($byPrice->items())->map->price()->all();
    expect($prices)->toBe(collect($prices)->sort()->values()->all());

    $brand = Brand::query()->where('name', 'Lindwurm Spiele')->firstOrFail();
    $byBrand = $component->set('sort', 'position')->set('brand', (string) $brand->id)->viewData('products');
    expect(collect($byBrand->items())->every(fn ($product) => $product->brandName() === 'Lindwurm Spiele'))->toBeTrue();

    $inStock = $component->set('brand', '')->set('inStock', true)->viewData('products');
    expect(collect($inStock->items())->every(fn ($product) => $product->variants()->contains(fn ($variant) => $variant->stock > 0)))->toBeTrue();
});

it('searches by name in both languages and by item number', function () {
    app()->setLocale('de');

    expect(Livewire::test(SearchPage::class)->set('q', 'sternen')->viewData('products')->total())->toBe(1)
        ->and(Livewire::test(SearchPage::class)->set('q', 'starfaring')->viewData('products')->total())->toBe(1)
        ->and(Livewire::test(SearchPage::class)->set('q', 'STR-002-EN')->viewData('products')->total())->toBe(1)
        ->and(Livewire::test(SearchPage::class)->set('q', '%')->viewData('products')->total())->toBe(0);

    $this->get('/de/suche?q=sternen')->assertOk()->assertSee('Sternenschifffahrt')->assertSee('noindex', false);
});

it('shows a product with variants, availability, legal price note and structured data', function () {
    $this->get('/de/produkt/sternenschifffahrt')->assertOk()
        ->assertSee(Money::format(8999, 'de')) // "89,99 €" with a non-breaking space
        ->assertSee('inkl. MwSt., zzgl.')
        ->assertSee('Auf Lager')
        ->assertSee('Vorbestellbar, erscheint am')
        ->assertSee(url('/de/hilfe/versand').'#vorbestellungen', false)
        ->assertSee('"@type":"Product"', false)
        ->assertSee('"availability":"https://schema.org/PreOrder"', false)
        ->assertSee('"@type":"BreadcrumbList"', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/product/starfaring').'">', false);

    $this->get('/en/product/starfaring')->assertOk()->assertSee('€89.99')->assertSee('incl. VAT, plus');
    $this->get('/de/produkt/starfaring')->assertNotFound();
});

it('serves product placeholder images as SVG', function () {
    $html = $this->get('/de/produkt/sternenschifffahrt')->getContent();
    preg_match('#/media/placeholder/de/(\d+)\.svg#', (string) $html, $match);

    $this->get($match[0])->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertSee('Sternenschifffahrt');

    $this->get('/media/placeholder/de/999999.svg')->assertNotFound();
});

it('lists all pages with language alternates in the sitemap', function () {
    $this->get('/sitemap.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<loc>'.url('/de/produkt/sternenschifffahrt').'</loc>', false)
        ->assertSee('hreflang="en" href="'.url('/en/product/starfaring').'"', false)
        ->assertSee('<loc>'.url('/en/help/returns').'</loc>', false);
});
