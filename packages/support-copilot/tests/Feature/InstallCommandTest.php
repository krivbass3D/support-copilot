<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    config(['ai.providers.gemini.key' => null]);

    $this->env = sys_get_temp_dir().'/copilot-install-'.bin2hex(random_bytes(4));
    File::makeDirectory($this->env);
    File::put($this->env.'/.env', "APP_NAME=Shop\n");
    app()->useEnvironmentPath($this->env);
});

afterEach(function () {
    File::deleteDirectory($this->env);
    File::delete(config_path('support-copilot.php'));
});

it('adds the demo mode to .env once and publishes the config', function () {
    $options = ['--admin' => 'none', '--demo' => true, '--no-migrate' => true, '--no-interaction' => true];

    $this->artisan('copilot:install', $options)->assertSuccessful();
    $this->artisan('copilot:install', $options)->assertSuccessful();

    $env = File::get($this->env.'/.env');

    expect(substr_count($env, 'SUPPORT_COPILOT_LLM_PROVIDER=fake'))->toBe(1)
        ->and(substr_count($env, 'GEMINI_API_KEY='))->toBe(1)
        ->and($env)->toStartWith("APP_NAME=Shop\n")
        ->and(File::exists(config_path('support-copilot.php')))->toBeTrue();
});

it('does not switch to demo mode unasked', function () {
    $this->artisan('copilot:install', ['--admin' => 'none', '--no-migrate' => true, '--no-interaction' => true])
        ->assertSuccessful();

    expect(File::get($this->env.'/.env'))->not->toContain('SUPPORT_COPILOT_LLM_PROVIDER');
});

it('asks about the admin panel and explains how to get Filament', function () {
    $this->artisan('copilot:install', ['--no-migrate' => true])
        ->expectsChoice('Where should operators answer support requests?', 'standalone', [
            'existing' => 'in my existing Filament panel',
            'standalone' => 'in a separate panel at /support-admin',
            'none' => 'no admin panel',
        ])
        ->expectsConfirmation('No GEMINI_API_KEY found. Use demo mode (answers quote your help pages, no model)?', 'no')
        ->expectsOutputToContain('Filament is not installed')
        ->assertSuccessful();
});

it('stops without PostgreSQL', function () {
    config([
        'database.default' => 'sqlite',
        'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
    ]);

    $this->artisan('copilot:install', ['--admin' => 'none'])
        ->expectsOutputToContain('PostgreSQL with pgvector is required')
        ->assertFailed();

    config(['database.default' => 'pgsql']);
});

it('rejects an unknown admin option', function () {
    $this->artisan('copilot:install', ['--admin' => 'nope'])->assertFailed();
});
