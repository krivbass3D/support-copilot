<?php

namespace Database\Seeders\Shop;

use App\Shop\Catalog\CatalogImporter;
use Illuminate\Database\Seeder;

/**
 * Imports the demo catalog (categories, brands, products) from JSON fixtures.
 */
class CatalogSeeder extends Seeder
{
    public function run(CatalogImporter $importer): void
    {
        $result = $importer->import(database_path('data/catalog'));

        $this->command?->info(sprintf(
            'Catalog: %d categories, %d brands, %d products, %d variants.',
            $result['categories'],
            $result['brands'],
            $result['products'],
            $result['variants'],
        ));
    }
}
