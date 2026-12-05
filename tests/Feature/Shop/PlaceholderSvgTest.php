<?php

use App\Shop\Catalog\PlaceholderSvg;

it('renders well-formed SVG with the title', function () {
    $svg = (new PlaceholderSvg)->render('Mühlenbaumeister', 'Familienspiele', '#e07a2f', 'familienspiele');

    $xml = simplexml_load_string($svg);

    expect($xml)->not->toBeFalse()
        ->and($xml->getName())->toBe('svg')
        ->and($svg)->toContain('Mühlenbaumeister')
        ->and($svg)->toContain('#e07a2f');
});

it('escapes text and rejects invalid colors', function () {
    $svg = (new PlaceholderSvg)->render('<script>alert(1)</script> & Co', 'x', 'red;"/><script>', 'unknown');

    expect(simplexml_load_string($svg))->not->toBeFalse()
        ->and($svg)->not->toContain('<script>')
        ->and($svg)->toContain('&lt;script&gt;')
        ->and($svg)->toContain('#555555');
});

it('wraps long titles to at most three lines', function () {
    $svg = (new PlaceholderSvg)->render(
        'Escape-Adventskalender: Die Weihnachtswerkstatt mit sehr langem Untertitel und noch mehr Text',
        'Rätsel- & Spielbücher',
        '#6b4f9a',
        'raetsel-und-spielbuecher',
    );

    expect(substr_count($svg, 'font-size="48"'))->toBeLessThanOrEqual(3);
});
