<?php

use App\Shop\Help\HelpRepository;
use App\Shop\Knowledge\HelpKnowledgeSource;
use Krivbass3d\SupportCopilot\Knowledge\Document;

it('turns every help section into a document with an anchor URL', function (string $locale) {
    $documents = iterator_to_array(app(HelpKnowledgeSource::class)->documents($locale), false);
    $sections = app(HelpRepository::class)->sections($locale);

    expect($documents)->toHaveCount(count($sections))
        ->and(array_unique(array_map(fn (Document $d) => $d->key, $documents)))->toHaveCount(count($documents))
        ->and(array_map(fn (Document $d) => $d->url, $documents))->each->toMatch("#^/{$locale}/(hilfe|help)/[a-z-]+\\#[a-z0-9-]+$#");
})->with(['de', 'en']);

it('uses the breadcrumb title and the section headings as keywords', function () {
    $documents = collect(app(HelpKnowledgeSource::class)->documents('de'))->keyBy('key');

    /** @var Document $faq */
    $faq = $documents['faq#konto-anlegen'];

    expect($faq->title)->toBe('Häufige Fragen (FAQ) › Kundenkonto › Wie lege ich ein Kundenkonto an?')
        ->and($faq->url)->toBe('/de/hilfe/faq#konto-anlegen')
        ->and($faq->keywords)->toBe(['Wie lege ich ein Kundenkonto an?', 'Kundenkonto'])
        ->and($faq->metadata)->toBe(['page' => 'faq', 'anchor' => 'konto-anlegen'])
        ->and($faq->content)->toContain('keine Registrierung');
});
