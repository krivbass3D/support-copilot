<?php

use Krivbass3d\SupportCopilot\Models\Chunk;

beforeEach(function () {
    config(['ai.providers.gemini.key' => null]);
});

it('passes all required checks', function () {
    $this->artisan('copilot:doctor')
        ->expectsOutputToContain('pgvector extension')
        ->expectsOutputToContain('german, english')
        ->expectsOutputToContain('pg_trgm')
        ->assertSuccessful();
});

it('only warns when the Gemini key is missing', function () {
    config(['support-copilot.llm.api_key' => null]);

    $this->artisan('copilot:doctor')
        ->expectsOutputToContain('not set yet')
        ->expectsOutputToContain('keyword search only')
        ->assertSuccessful();
});

it('fails when no assistant locales are configured', function () {
    config(['support-copilot.locales' => []]);

    $this->artisan('copilot:doctor')->assertFailed();
});

it('reports the embeddings model when a key is set', function () {
    config(['ai.providers.gemini.key' => 'test-key']);

    $this->artisan('copilot:doctor')
        ->expectsOutputToContain('gemini/gemini-embedding-001@768')
        ->assertSuccessful();
});

it('reports the size of the retrieval index', function () {
    $this->artisan('copilot:doctor')->expectsOutputToContain('empty, run php artisan copilot:index');

    Chunk::query()->create([
        'source' => 'help', 'source_key' => 'a', 'locale' => 'de', 'title' => 'A', 'content' => 'Text',
        'keywords' => 'A', 'metadata' => [], 'content_hash' => str_repeat('a', 64), 'ts_config' => 'german',
    ]);

    $this->artisan('copilot:doctor')
        ->expectsOutputToContain('1 chunks, 1 without embedding')
        ->assertSuccessful();
});
