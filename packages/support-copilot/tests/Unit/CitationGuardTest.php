<?php

use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Answering\CitationGuard;

/**
 * @return array<int, Citation>
 */
function guardSources(): array
{
    return [
        1 => new Citation(1, 'Versandkosten', '/de/hilfe/versand#versandkosten', 'help', 'versand#versandkosten'),
        2 => new Citation(2, 'Mühlenbaumeister', '/de/produkt/muehlenbaumeister', 'product', 'FAM-001', productId: 7),
        3 => new Citation(3, 'Lieferzeiten', '/de/hilfe/versand#lieferzeiten', 'help', 'versand#lieferzeiten'),
    ];
}

it('keeps cited sentences and renumbers markers in order of use', function () {
    $result = (new CitationGuard)->check(
        'Nach Österreich dauert es 3–5 Werktage [3]. Der Versand kostet 9,90 € [1].',
        guardSources(),
    );

    expect($result->text)->toBe('Nach Österreich dauert es 3–5 Werktage [1]. Der Versand kostet 9,90 € [2].')
        ->and(array_map(fn (Citation $c) => [$c->number, $c->sourceKey], $result->citations))
        ->toBe([[1, 'versand#lieferzeiten'], [2, 'versand#versandkosten']])
        ->and($result->removed)->toBe([]);
});

it('drops sentences without a valid source', function () {
    $result = (new CitationGuard)->check(
        'Die Lieferung dauert 1–3 Werktage [3]. Wir sind die Besten. Express gibt es auch [9].',
        guardSources(),
    );

    expect($result->text)->toBe('Die Lieferung dauert 1–3 Werktage [1].')
        ->and(array_column($result->removed, 'reason'))->toBe([CitationGuard::NO_CITATION, CitationGuard::NO_CITATION]);
});

it('drops price and stock claims about products but keeps help prices', function () {
    $result = (new CitationGuard)->check(
        'Mühlenbaumeister ist ein Familienspiel für 2–4 Personen [2]. Es kostet 34,99 € [2]. '
        .'Es ist sofort lieferbar [2]. Der Versand kostet 4,95 € [1].',
        guardSources(),
    );

    expect($result->text)->toBe('Mühlenbaumeister ist ein Familienspiel für 2–4 Personen [1]. Der Versand kostet 4,95 € [2].')
        ->and(array_column($result->removed, 'reason'))->toBe([CitationGuard::PRICE_OR_STOCK, CitationGuard::PRICE_OR_STOCK]);
});

it('drops English stock claims about products', function () {
    $result = (new CitationGuard)->check('The game is currently in stock [2].', guardSources());

    expect($result->text)->toBe('')->and($result->citations)->toBe([]);
});

it('drops Russian price and stock claims about products but keeps help prices', function () {
    $result = (new CitationGuard)->check(
        'Мюленбаумайстер — семейная игра для 2–4 игроков [2]. Цена игры 34,99 евро [2]. '
        .'Сейчас игра есть в наличии [2]. Игра стоит недорого [2]. Доставка по Германии занимает 1–3 рабочих дня [3].',
        guardSources(),
    );

    expect($result->text)->toBe('Мюленбаумайстер — семейная игра для 2–4 игроков [1]. Доставка по Германии занимает 1–3 рабочих дня [2].')
        ->and(array_column($result->removed, 'reason'))
        ->toBe([CitationGuard::PRICE_OR_STOCK, CitationGuard::PRICE_OR_STOCK, CitationGuard::PRICE_OR_STOCK]);
});

it('does not treat Russian words containing "цен" as prices', function () {
    $result = (new CitationGuard)->check('У игры высокая оценка и красивая сцена на коробке [2].', guardSources());

    expect($result->removed)->toBe([]);
});

it('moves markers placed after the full stop and splits grouped markers', function () {
    $result = (new CitationGuard)->check('Die Lieferung dauert 1–3 Werktage. [3, 1] Mehr gibt es nicht.', guardSources());

    expect($result->text)->toBe('Die Lieferung dauert 1–3 Werktage [1][2].');
});

it('does not split sentences at abbreviations and ordinal numbers', function (string $text) {
    expect((new CitationGuard)->sentences($text))->toHaveCount(1);
})->with([
    'Für Spiele wie z. B. Kartenspiele gilt das auch [1].',
    'Die Ware kommt am 3. Werktag an [1].',
    'Versand inkl. Verpackung kostet 4,95 € [1].',
]);

it('accepts order tool markers, hides them and reports the cited facts', function () {
    $result = (new CitationGuard)->check(
        'Deine Bestellung WH-DE4AY8 ist unterwegs [O1]. Laut DHL gibt es eine Verzögerung [O2][3]. Sie ist verloren [O9].',
        guardSources(),
        [1 => ['WH-DE4AY8'], 2 => ['WH-DE4AY8']],
    );

    expect($result->text)->toBe('Deine Bestellung WH-DE4AY8 ist unterwegs. Laut DHL gibt es eine Verzögerung [1].')
        ->and($result->facts)->toBe([1, 2])
        ->and($result->removed)->toBe([['sentence' => 'Sie ist verloren [O9].', 'reason' => CitationGuard::NO_CITATION]]);
});

it('does not treat an order number before the full stop as an abbreviation', function () {
    $result = (new CitationGuard)->check('Das betrifft WH-DE4AY8. Der Versand kostet 4,95 € [1].', guardSources());

    expect($result->text)->toBe('Der Versand kostet 4,95 € [1].');
});
