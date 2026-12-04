<?php

use App\Shop\Help\HelpRepository;
use App\Shop\Help\HelpSection;

/**
 * Validates the real help content in resources/content/help.
 */
const HELP_PAGES = ['versand', 'rueckgabe', 'zahlung', 'garantie', 'spieleberatung', 'faq', 'impressum', 'datenschutz'];

dataset('help pages', HELP_PAGES);

it('lists all help pages in the config', function () {
    expect(HelpRepository::fromConfig()->keys())->toBe(HELP_PAGES);
});

it('exists in German and English with a title', function (string $key) {
    $repository = HelpRepository::fromConfig();

    foreach (['de', 'en'] as $locale) {
        $page = $repository->page($key, $locale);

        expect($page->title)->not->toBe($key)
            ->and($page->sections)->not->toBeEmpty();
    }
})->with('help pages');

it('uses the same anchors in both languages', function (string $key) {
    $repository = HelpRepository::fromConfig();
    $anchors = fn (string $locale) => array_map(fn (HelpSection $s) => $s->anchor, $repository->page($key, $locale)->sections);

    expect($anchors('en'))->toBe($anchors('de'));
})->with('help pages');

it('has unique, URL-safe anchors and no empty sections', function (string $key) {
    $sections = HelpRepository::fromConfig()->page($key, 'de')->sections;
    $anchors = array_map(fn (HelpSection $s) => $s->anchor, $sections);

    expect($anchors)->toBe(array_values(array_unique($anchors)));

    foreach ($sections as $section) {
        expect($section->anchor)->toMatch('/^[a-z0-9]+(-[a-z0-9]+)*$/')
            ->and(mb_strlen($section->markdown))->toBeGreaterThan(20, "{$key}#{$section->anchor}");
    }
})->with('help pages');

it('states the shipping costs agreed for the shop', function () {
    $de = HelpRepository::fromConfig()->page('versand', 'de')->section('versandkosten');
    $en = HelpRepository::fromConfig()->page('versand', 'en')->section('versandkosten');

    expect($de?->markdown)->toContain('4,95 €', '9,90 €', '14,90 €', '50 €', '80 €')
        ->and($en?->markdown)->toContain('€4.95', '€9.90', '€14.90', '€50', '€80');
});

it('marks the legal pages as demo content', function () {
    $repository = HelpRepository::fromConfig();

    foreach (['impressum', 'datenschutz'] as $key) {
        expect($repository->page($key, 'de')->section('demo-hinweis'))->not->toBeNull()
            ->and($repository->page($key, 'en')->section('demo-hinweis'))->not->toBeNull();
    }

    expect($repository->page('impressum', 'de')->html)->toContain('wuerfelhafen.example');
});
