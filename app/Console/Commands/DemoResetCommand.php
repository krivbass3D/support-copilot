<?php

namespace App\Console\Commands;

use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\CustomerSeeder;
use Database\Seeders\Shop\OrderSeeder;
use Illuminate\Console\Command;

/**
 * Resets the public demo to its initial state: catalog, customers and
 * orders, then updates the retrieval index. Admin (staff) accounts and
 * shop settings are kept.
 */
class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset {--force : Run without confirmation (required in production)}';

    protected $description = 'Reset demo catalog, customers and orders to the seeded state';

    public function handle(): int
    {
        if (! $this->option('force')) {
            if ($this->laravel->isProduction()) {
                $this->components->error('Refusing to reset in production without --force.');

                return self::FAILURE;
            }

            if (! $this->confirm('This deletes all customers and orders and re-imports the catalog. Continue?', true)) {
                return self::FAILURE;
            }
        }

        foreach ([CatalogSeeder::class, CustomerSeeder::class, OrderSeeder::class] as $seeder) {
            $this->call('db:seed', ['--class' => $seeder, '--force' => true]);
        }

        // Incremental: unchanged help sections and products keep their embeddings.
        if ($this->call('copilot:index') !== self::SUCCESS) {
            return self::FAILURE;
        }

        $this->components->info('Demo data has been reset.');

        return self::SUCCESS;
    }
}
