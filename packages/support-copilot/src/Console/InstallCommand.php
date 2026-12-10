<?php

namespace Krivbass3d\SupportCopilot\Console;

use Filament\PanelProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use Krivbass3d\SupportCopilot\Answering\FakeLlm;
use Throwable;

/**
 * First-time setup in a host app. Safe to run again: existing config files,
 * .env values and the panel provider are never overwritten.
 */
class InstallCommand extends Command
{
    protected $signature = 'copilot:install
        {--admin= : Operator panel: existing (your Filament panel), standalone (/support-admin) or none}
        {--demo : Without an API key, answer in demo mode (no model calls)}
        {--no-migrate : Do not run the migrations}';

    protected $description = 'Set up Support-Copilot: config, admin panel, .env and migrations';

    private const ADMIN = ['existing', 'standalone', 'none'];

    public function handle(): int
    {
        $admin = $this->option('admin');

        if ($admin !== null && ! in_array($admin, self::ADMIN, true)) {
            $this->components->error('--admin must be one of: '.implode(', ', self::ADMIN));

            return self::FAILURE;
        }

        if (($problem = $this->databaseProblem()) !== null) {
            $this->components->error($problem);

            return self::FAILURE;
        }

        $this->publishConfig();

        $admin ??= $this->choice('Where should operators answer support requests?', [
            'existing' => 'in my existing Filament panel',
            'standalone' => 'in a separate panel at /support-admin',
            'none' => 'no admin panel',
        ], 'none');

        $this->setUpEnvironment();

        if (! $this->option('no-migrate') && $this->confirm('Run the migrations now?', true)) {
            $this->call('migrate');
        }

        $this->setUpAdmin((string) $admin);

        $this->newLine();
        $this->components->info('Next steps');
        $this->components->bulletList([
            'Put help pages into resources/support-copilot/{locale}/*.md (or register your own knowledge sources)',
            'For order questions: php artisan copilot:make-order-gateway',
            'php artisan copilot:index',
            'php artisan copilot:doctor',
            'Add <x-support-copilot::widget /> to your layout',
        ]);

        return self::SUCCESS;
    }

    private function databaseProblem(): ?string
    {
        try {
            $driver = DB::connection()->getDriverName();

            if ($driver !== 'pgsql') {
                return "PostgreSQL with pgvector is required, the default connection uses {$driver}.";
            }

            $available = DB::table('pg_available_extensions')->whereIn('name', ['vector', 'pg_trgm'])->pluck('name')->all();
        } catch (Throwable $e) {
            return 'Database not reachable: '.$e->getMessage();
        }

        $missing = array_diff(['vector', 'pg_trgm'], $available);

        return $missing === []
            ? null
            : 'This Postgres server lacks the extension(s): '.implode(', ', $missing).'. Install them (e.g. image pgvector/pgvector) and run again.';
    }

    private function publishConfig(): void
    {
        $this->call('vendor:publish', ['--tag' => 'support-copilot-config']);

        if (! File::exists(config_path('ai.php'))) {
            $this->call('vendor:publish', ['--tag' => 'ai-config']);
        }
    }

    private function setUpEnvironment(): void
    {
        $values = ['GEMINI_API_KEY' => ''];

        if (blank(config('ai.providers.gemini.key'))) {
            $demo = $this->option('demo')
                || ($this->input->isInteractive() && $this->confirm('No GEMINI_API_KEY found. Use demo mode (answers quote your help pages, no model)?', true));

            if ($demo) {
                $values['SUPPORT_COPILOT_LLM_PROVIDER'] = FakeLlm::PROVIDER;
            }

            $this->components->warn('Free key: https://aistudio.google.com/apikey. Put it into GEMINI_API_KEY in .env'
                .($demo ? ' and remove SUPPORT_COPILOT_LLM_PROVIDER=fake.' : '.'));
        }

        $this->addToEnvironment($values);
    }

    /**
     * Appends the variables that .env does not have yet.
     *
     * @param  array<string, string>  $values
     */
    private function addToEnvironment(array $values): void
    {
        $path = $this->laravel->environmentFilePath();

        if (! File::exists($path)) {
            $this->components->warn('No .env file, add these variables yourself: '.implode(', ', array_keys($values)));

            return;
        }

        $current = File::get($path);
        $lines = [];

        foreach ($values as $name => $value) {
            if (preg_match('/^\s*'.preg_quote($name, '/').'\s*=/m', $current) !== 1) {
                $lines[] = "{$name}={$value}";
            } elseif ($value !== '') {
                $this->components->warn("{$name} is already in .env, set it to {$value} yourself if you want to.");
            }
        }

        if ($lines !== []) {
            File::append($path, "\n# Support-Copilot\n".implode("\n", $lines)."\n");
            $this->components->info('Added to .env: '.implode(', ', array_map(fn (string $line) => strtok($line, '='), $lines)));
        }
    }

    private function setUpAdmin(string $admin): void
    {
        if ($admin === 'none') {
            return;
        }

        if (! class_exists(PanelProvider::class)) {
            $this->components->warn('Filament is not installed. Run: composer require filament/filament:"^4.0", then php artisan copilot:install --admin='.$admin);

            return;
        }

        if ($admin === 'existing') {
            $this->components->info('Add the plugin to your panel provider:');
            $this->line('    ->plugin(\Krivbass3d\SupportCopilot\Filament\SupportCopilotPlugin::make())');

            return;
        }

        $path = app_path('Providers/Filament/SupportAdminPanelProvider.php');

        if (File::exists($path)) {
            $this->components->warn("{$path} already exists, not changed.");

            return;
        }

        $namespace = $this->laravel->getNamespace().'Providers\\Filament';

        File::ensureDirectoryExists(dirname($path));
        File::put($path, str_replace(
            '{{ namespace }}',
            $namespace,
            File::get(__DIR__.'/../../stubs/support-admin-panel.stub'),
        ));
        ServiceProvider::addProviderToBootstrapFile($namespace.'\\SupportAdminPanelProvider', $this->laravel->getBootstrapProvidersPath());

        $this->components->info('Created the panel at /support-admin.');
        $this->components->warn('Before production, let your User model implement Filament\Models\Contracts\FilamentUser and allow only operators in canAccessPanel().');
    }
}
