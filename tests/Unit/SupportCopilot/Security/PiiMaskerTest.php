<?php

use Krivbass3d\SupportCopilot\Security\PiiMasker;

it('masks personal data', function (string $text, string $expected, string $type) {
    $masked = (new PiiMasker)->mask($text);

    expect($masked->text)->toBe($expected)
        ->and($masked->counts)->toBe([$type => 1]);
})->with([
    'e-mail' => ['Meine Adresse ist anna.schmidt+shop@example.de, bitte antworten.', 'Meine Adresse ist [EMAIL], bitte antworten.', 'email'],
    'IBAN with spaces' => ['Bitte erstattet auf DE89 3704 0044 0532 0130 00 danke', 'Bitte erstattet auf [IBAN] danke', 'iban'],
    'IBAN compact' => ['IBAN: AT611904300234573201', 'IBAN: [IBAN]', 'iban'],
    'card' => ['Karte 4111 1111 1111 1111 wurde belastet', 'Karte [CARD] wurde belastet', 'card'],
    'phone international' => ['Ruf mich an: +49 151 23456789', 'Ruf mich an: [PHONE]', 'phone'],
    'phone with (0)' => ['Tel. 0049 (0)30 1234567', 'Tel. [PHONE]', 'phone'],
    'phone Swiss' => ['Nummer +41 44 123 45 67 bitte', 'Nummer [PHONE] bitte', 'phone'],
    'phone national slash' => ['Telefon 030/1234567', 'Telefon [PHONE]', 'phone'],
    'phone area code in brackets' => ['Telefon (0511) 123456', 'Telefon [PHONE]', 'phone'],
    'phone mobile' => ['Handy 0151 23456789.', 'Handy [PHONE].', 'phone'],
    'street + city' => ['Lieferung an Hauptstraße 12, 10115 Berlin bitte', 'Lieferung an [ADDRESS] bitte', 'address'],
    'street two words' => ['Ich wohne Berliner Str. 5a.', 'Ich wohne [ADDRESS].', 'address'],
    'postcode + city' => ['Ich wohne in 80331 München.', 'Ich wohne in [ADDRESS].', 'address'],
    'Swiss postcode' => ['Versand nach CH-8001 Zürich?', 'Versand nach [ADDRESS]?', 'address'],
]);

it('keeps order numbers, dates, prices and product facts', function (string $text) {
    $masked = (new PiiMasker)->mask($text);

    expect($masked->text)->toBe($text)
        ->and($masked->changed())->toBeFalse();
})->with([
    'Wo ist meine Bestellung WH-AB12CD?',
    'Bestellung WH 123456 vom 12.03.2026',
    'Der Versand kostet 9,90 € und dauert 3–5 Werktage.',
    'Puzzle mit 1000 Teilen für 2–4 Personen ab 8 Jahren',
    'Lieferung bis 24.12.2026 möglich?',
    'Rückgabe innerhalb von 14 Tagen, Artikelnummer FAM-001',
    'Tracking 00340434161094000000 bei DHL',
]);

it('masks several values and reports them', function () {
    $masked = (new PiiMasker)->mask('Mail a@b.de oder c@d.com, Tel. +49 30 1234567');

    expect($masked->text)->toBe('Mail [EMAIL] oder [EMAIL], Tel. [PHONE]')
        ->and($masked->counts)->toBe(['email' => 2, 'phone' => 1])
        ->and($masked->values)->toHaveCount(3);
});

it('masks only the configured types and can be disabled', function () {
    expect((new PiiMasker([PiiMasker::EMAIL]))->mask('a@b.de +49 30 1234567')->text)->toBe('[EMAIL] +49 30 1234567')
        ->and((new PiiMasker(enabled: false))->mask('a@b.de')->text)->toBe('a@b.de');
});
