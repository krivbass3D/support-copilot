<?php

use App\Shop\Help\HelpRepository;

/**
 * Behaviour of the Markdown loader, using a temporary content folder.
 */
function helpFixture(array $files): HelpRepository
{
    $dir = sys_get_temp_dir().'/help-'.bin2hex(random_bytes(6));

    foreach ($files as $name => $contents) {
        @mkdir(dirname("{$dir}/{$name}"), recursive: true);
        file_put_contents("{$dir}/{$name}", $contents);
    }

    return new HelpRepository($dir, ['info' => ['de' => 'info-de', 'en' => 'info-en']], ['de' => 'hilfe', 'en' => 'help']);
}

const HELP_FIXTURE = <<<'MD'
# Info

## Versand {#versand}

Wir versenden mit **DHL**.

## Fragen {#fragen}

### Wie lange dauert es? {#dauer}

1–3 Werktage.

### Was kostet es? {#kosten}

| Land | Preis |
|---|---|
| DE | 4,95 € |

## Rückgabe {#rueckgabe}

30 Tage.
MD;

it('splits a page into sections with anchors, groups and URLs', function () {
    $page = helpFixture(['de/info.md' => HELP_FIXTURE])->page('info', 'de');

    expect($page->title)->toBe('Info')
        ->and($page->path)->toBe('/de/hilfe/info-de')
        ->and(array_map(fn ($s) => $s->anchor, $page->sections))->toBe(['versand', 'dauer', 'kosten', 'rueckgabe']);

    $dauer = $page->section('dauer');

    expect($dauer?->group)->toBe('Fragen')
        ->and($dauer?->title())->toBe('Info › Fragen › Wie lange dauert es?')
        ->and($dauer?->url())->toBe('/de/hilfe/info-de#dauer')
        ->and($dauer?->markdown)->toBe('1–3 Werktage.')
        ->and($page->section('kosten')?->markdown)->toContain('| DE | 4,95 € |')
        ->and($page->section('rueckgabe')?->group)->toBeNull()
        ->and($page->section('versand')?->markdown)->toBe('Wir versenden mit **DHL**.');
});

it('renders HTML with heading ids and escapes raw HTML', function () {
    $page = helpFixture(['de/info.md' => HELP_FIXTURE."\n\n<script>alert(1)</script>\n"])->page('info', 'de');

    expect($page->html)->toContain('<h2 id="versand">Versand</h2>')
        ->and($page->html)->toContain('<table>')
        ->and($page->html)->not->toContain('<script>');
});

it('finds pages by localized slug', function () {
    $repository = helpFixture(['de/info.md' => HELP_FIXTURE, 'en/info.md' => HELP_FIXTURE]);

    expect($repository->findBySlug('info-en', 'en')?->key)->toBe('info')
        ->and($repository->findBySlug('info-en', 'de'))->toBeNull();
});

it('rejects headings without an anchor', function () {
    helpFixture(['de/info.md' => "# Info\n\n## Ohne Anker\n\nText."])->page('info', 'de');
})->throws(InvalidArgumentException::class, 'has no {#anchor}');

it('rejects missing files and unknown pages', function () {
    $repository = helpFixture([]);

    expect(fn () => $repository->page('info', 'de'))->toThrow(InvalidArgumentException::class, 'not found')
        ->and(fn () => $repository->page('nope', 'de'))->toThrow(InvalidArgumentException::class, 'Unknown help page');
});
