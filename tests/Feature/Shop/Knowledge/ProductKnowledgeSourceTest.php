<?php

use App\Shop\Knowledge\ProductKnowledgeSource;
use App\Shop\Support\LocalizedUrl;
use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Krivbass3d\SupportCopilot\Knowledge\Document;
use Lunar\Models\ProductVariant;

beforeEach(function () {
    $this->seed([ShopSettingsSeeder::class, CatalogSeeder::class]);
    LocalizedUrl::flush();
});

it('yields one document per published product and locale', function (string $locale) {
    $documents = iterator_to_array(app(ProductKnowledgeSource::class)->documents($locale), false);

    expect($documents)->toHaveCount(50)
        ->and(array_unique(array_map(fn (Document $d) => $d->key, $documents)))->toHaveCount(50)
        ->and(app()->getLocale())->toBe('de');
})->with(['de', 'en']);

it('describes a product with its stable facts in the locale', function () {
    $documents = collect(app(ProductKnowledgeSource::class)->documents('de'))->keyBy('key');
    $productId = ProductVariant::query()->where('sku', 'FAM-001-DE')->value('product_id');

    /** @var Document $doc */
    $doc = $documents['FAM-001'];

    expect($doc->title)->toBe('Mühlenbaumeister')
        ->and($doc->url)->toBe('/de/produkt/muehlenbaumeister')
        ->and($doc->metadata)->toBe(['product_id' => $productId, 'sku' => 'FAM-001'])
        ->and($doc->content)->toContain('Baut gemeinsam das schönste Mühlental')
        ->and($doc->content)->toContain('Spielende: 2–4')
        ->and($doc->content)->toContain('Alter ab: 8')
        ->and($doc->content)->toContain('Varianten: Deutsch, Englisch')
        ->and($doc->content)->not->toContain('<p>')
        ->and($doc->keywords[0])->toBe('Mühlenbaumeister');
});

it('uses English labels and URLs for English documents', function () {
    $doc = collect(app(ProductKnowledgeSource::class)->documents('en'))->keyBy('key')['FAM-001'];

    expect($doc->title)->toBe('Mill Master Builder')
        ->and($doc->url)->toBe('/en/product/mill-master-builder')
        ->and($doc->content)->toContain('Players: 2–4');
});

it('does not index prices or stock, which change', function () {
    $content = collect(app(ProductKnowledgeSource::class)->documents('de'))->pluck('content')->implode("\n");

    expect($content)->not->toContain('€')
        ->and($content)->not->toContain('39,99')
        ->and($content)->not->toMatch('/lagernd|ausverkauft|auf Lager/i');
});
