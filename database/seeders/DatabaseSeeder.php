<?php

namespace Database\Seeders;

use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\CustomerSeeder;
use Database\Seeders\Shop\OrderSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the demo shop.
     *
     * Model events stay enabled: Lunar observers keep defaults unique,
     * cascade deletes and generate URLs.
     */
    public function run(): void
    {
        $this->call([
            ShopSettingsSeeder::class,
            CatalogSeeder::class,
            CustomerSeeder::class,
            OrderSeeder::class,
        ]);
    }
}
