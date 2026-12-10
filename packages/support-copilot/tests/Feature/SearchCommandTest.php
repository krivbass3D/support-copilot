<?php

use Krivbass3d\SupportCopilot\Models\Chunk;

beforeEach(function () {
    config(['ai.providers.gemini.key' => null]);
});

it('prints the top results with the rank of each signal', function () {
    Chunk::query()->create([
        'source' => 'help', 'source_key' => 'versand#kosten', 'locale' => 'de', 'position' => 0,
        'title' => 'Versand › Versandkosten', 'url' => '/de/hilfe/versand#versandkosten',
        'content' => 'Der Versand nach Österreich kostet 9,90 €.', 'keywords' => 'Versandkosten',
        'metadata' => [], 'content_hash' => str_repeat('a', 64), 'ts_config' => 'german',
    ]);

    $this->artisan('copilot:search', ['query' => 'Versand Österreich', '--locale' => 'de'])
        ->expectsOutputToContain('/de/hilfe/versand#versandkosten')
        ->assertSuccessful();
});

it('hints at indexing when nothing is found', function () {
    $this->artisan('copilot:search', ['query' => 'Versand'])
        ->expectsOutputToContain('copilot:index')
        ->assertSuccessful();
});
