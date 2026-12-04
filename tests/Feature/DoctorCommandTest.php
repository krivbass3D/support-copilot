<?php

it('passes all required checks', function () {
    $this->artisan('copilot:doctor')
        ->expectsOutputToContain('pgvector extension')
        ->expectsOutputToContain('german, english')
        ->assertSuccessful();
});

it('only warns when the Gemini key is missing', function () {
    config(['support-copilot.llm.api_key' => null]);

    $this->artisan('copilot:doctor')
        ->expectsOutputToContain('not set yet')
        ->assertSuccessful();
});

it('fails when no assistant locales are configured', function () {
    config(['support-copilot.locales' => []]);

    $this->artisan('copilot:doctor')->assertFailed();
});
