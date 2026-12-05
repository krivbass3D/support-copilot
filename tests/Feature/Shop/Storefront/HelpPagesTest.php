<?php

use App\Shop\Help\HelpRepository;
use App\Shop\Support\LocalizedUrl;
use Database\Seeders\Shop\ShopSettingsSeeder;

beforeEach(function () {
    $this->withoutVite();
    LocalizedUrl::flush();
    $this->seed(ShopSettingsSeeder::class);
});

it('renders every help page in both languages with section anchors', function () {
    $help = app(HelpRepository::class);

    foreach (['de', 'en'] as $locale) {
        foreach ($help->pages($locale) as $page) {
            $response = $this->get($page->path)->assertOk()->assertSee($page->title);

            foreach ($page->sections as $section) {
                $response->assertSee('id="'.$section->anchor.'"', false);
            }
        }
    }

    $this->get('/de/hilfe')->assertOk()->assertSee('Versand');
    $this->get('/en/help')->assertOk()->assertSee('Shipping');
    $this->get('/de/hilfe/shipping')->assertNotFound();
});

it('links the help page to the same page in the other language', function () {
    $this->get('/de/hilfe/rueckgabe')
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/help/returns').'">', false);
});

it('shows the fictional legal notice unless real details are configured', function () {
    $this->get('/de/hilfe/impressum')->assertOk()->assertSee('Würfelhafen GmbH (fiktiv)');

    config([
        'shop.legal.name' => 'Erika Beispiel',
        'shop.legal.address' => 'Beispielweg 1 | 12345 Beispielstadt',
        'shop.legal.email' => 'demo@example.org',
    ]);

    $this->get('/de/hilfe/impressum')->assertOk()
        ->assertSee('Erika Beispiel')
        ->assertSee('12345 Beispielstadt')
        ->assertSee('demo@example.org')
        ->assertDontSee('Würfelhafen GmbH (fiktiv)');
});
