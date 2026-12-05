<?php

/**
 * Validates the catalog JSON fixtures without touching the database.
 */
function catalogJson(string $file): mixed
{
    return json_decode((string) file_get_contents(database_path("data/catalog/{$file}")), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * @return list<array<string, mixed>>
 */
function catalogProducts(): array
{
    return collect(catalogJson('categories.json'))
        ->flatMap(fn (array $category) => catalogJson("products/{$category['handle']}.json"))
        ->all();
}

it('has five categories with a product file each', function () {
    $categories = catalogJson('categories.json');

    expect($categories)->toHaveCount(5);

    foreach ($categories as $category) {
        expect(database_path("data/catalog/products/{$category['handle']}.json"))->toBeFile()
            ->and($category['tax_class'])->toBeIn(['standard', 'reduced']);
    }
});

it('has about fifty products with unique SKUs', function () {
    $products = catalogProducts();
    $skus = collect($products)->flatMap(fn (array $product) => array_column($product['variants'], 'sku'));

    expect(count($products))->toBeGreaterThanOrEqual(45)->toBeLessThanOrEqual(60)
        ->and($skus->duplicates())->toBeEmpty();
});

it('has German and English texts for every product', function () {
    foreach (catalogProducts() as $product) {
        foreach (['name', 'short_description', 'description'] as $field) {
            expect($product[$field]['de'] ?? '')->not->toBeEmpty("{$product['sku']} {$field}.de")
                ->and($product[$field]['en'] ?? '')->not->toBeEmpty("{$product['sku']} {$field}.en");
        }
    }
});

it('references only known brands, genres and option values', function () {
    $brands = array_column(catalogJson('brands.json'), 'handle');
    $taxonomy = catalogJson('taxonomy.json');

    foreach (catalogProducts() as $product) {
        expect($product['brand'])->toBeIn($brands);

        foreach ($product['genres'] as $genre) {
            expect($taxonomy['genres'])->toHaveKey($genre);
        }

        foreach ($product['variants'] as $variant) {
            expect(array_keys($variant['options']))->toBe($product['options'], $variant['sku']);

            foreach ($variant['options'] as $option => $value) {
                expect($taxonomy['options'][$option]['values'])->toHaveKey($value);
            }

            expect($variant['price'])->toMatch('/^\d+\.\d{2}$/');
        }
    }
});
