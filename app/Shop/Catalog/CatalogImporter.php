<?php

namespace App\Shop\Catalog;

use Database\Seeders\Shop\ShopSettingsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Lunar\FieldTypes\Number;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\AttributeGroup;
use Lunar\Models\Brand;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Currency;
use Lunar\Models\Language;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductOption;
use Lunar\Models\ProductOptionValue;
use Lunar\Models\ProductType;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use Lunar\Models\Url;

/**
 * Imports the demo catalog from the JSON fixtures in database/data/catalog.
 *
 * Idempotent: categories are matched by their German slug, brands by name,
 * products by the SKU of their first variant, variants by SKU.
 */
class CatalogImporter
{
    public const PRODUCT_TYPE_GAME = 'Spiel';

    public const PRODUCT_TYPE_BOOK = 'Buch';

    /**
     * Product attributes: handle => [type, de label, en label, game, book].
     *
     * @var array<string, array{0: class-string, 1: string, 2: string, 3: bool, 4: bool}>
     */
    private const PRODUCT_ATTRIBUTES = [
        'short_description' => [TranslatedText::class, 'Kurzbeschreibung', 'Short description', true, true],
        'genres' => [TranslatedText::class, 'Genres', 'Genres', true, true],
        'designer' => [Text::class, 'Autor/in', 'Designer', true, true],
        'players_min' => [Number::class, 'Spielende (min.)', 'Players (min)', true, true],
        'players_max' => [Number::class, 'Spielende (max.)', 'Players (max)', true, true],
        'age_min' => [Number::class, 'Alter ab', 'Minimum age', true, true],
        'play_time_min' => [Number::class, 'Spieldauer (Min.)', 'Play time (min)', true, false],
        'complexity' => [Number::class, 'Komplexität (1–5)', 'Complexity (1–5)', true, false],
        'pages' => [Number::class, 'Seiten', 'Pages', false, true],
    ];

    private string $path;

    /** @var array<string, Language> */
    private array $languages = [];

    private Currency $currency;

    /** @var array<string, TaxClass> */
    private array $taxClasses = [];

    /** @var array<string, array<string, mixed>> */
    private array $categories = [];

    /** @var array<string, Collection> */
    private array $collections = [];

    /** @var array<string, Brand> */
    private array $brands = [];

    /** @var array<string, ProductOption> */
    private array $options = [];

    /** @var array<string, array<string, ProductOptionValue>> */
    private array $optionValues = [];

    /** @var array<string, array{de: string, en: string}> */
    private array $genres = [];

    /** @var array<string, ProductType> */
    private array $productTypes = [];

    /**
     * @return array{categories: int, brands: int, products: int, variants: int}
     */
    public function import(string $path): array
    {
        $this->path = rtrim($path, '/');

        return DB::transaction(function () {
            $this->loadSettings();
            $this->importAttributes();
            $this->importOptions();
            $this->importBrands();
            $this->importCategories();
            [$products, $variants] = $this->importProducts();

            return [
                'categories' => count($this->collections),
                'brands' => count($this->brands),
                'products' => $products,
                'variants' => $variants,
            ];
        });
    }

    /**
     * Deterministic EAN-13 from the SKU. Prefix 20–29 is reserved for
     * internal numbering, so these never clash with real retail products.
     */
    public static function ean(string $sku): string
    {
        $body = '2'.str_pad((string) (crc32($sku) % 100_000_000_000), 11, '0', STR_PAD_LEFT);

        $sum = 0;
        foreach (str_split($body) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 1 : 3);
        }

        return $body.((10 - $sum % 10) % 10);
    }

    private function loadSettings(): void
    {
        foreach (['de', 'en'] as $code) {
            $this->languages[$code] = Language::query()->where('code', $code)->firstOr(
                fn () => throw new InvalidArgumentException("Language [{$code}] missing, run ShopSettingsSeeder first."),
            );
        }

        $this->currency = Currency::query()->where('code', 'EUR')->firstOr(
            fn () => throw new InvalidArgumentException('Currency EUR missing, run ShopSettingsSeeder first.'),
        );

        $this->taxClasses = [
            'standard' => TaxClass::query()->where('name', ShopSettingsSeeder::TAX_CLASS_STANDARD)->firstOrFail(),
            'reduced' => TaxClass::query()->where('name', ShopSettingsSeeder::TAX_CLASS_REDUCED)->firstOrFail(),
        ];

        $taxonomy = $this->readJson('taxonomy.json');
        $this->genres = $taxonomy['genres'];
    }

    private function importAttributes(): void
    {
        $productMorph = Product::morphName();
        $variantMorph = ProductVariant::morphName();
        $collectionMorph = Collection::morphName();

        // Base attributes as created by lunar:install (also on a bare database, e.g. in tests), with German labels.
        foreach ([$productMorph => 'details', $collectionMorph => 'collection_details'] as $type => $groupHandle) {
            $baseGroup = AttributeGroup::query()->updateOrCreate(
                ['handle' => $groupHandle],
                ['attributable_type' => $type, 'name' => ['de' => 'Details', 'en' => 'Details'], 'position' => 1],
            );
            $this->attribute($type, 'name', TranslatedText::class, 'Name', 'Name', 'main', $baseGroup->id, required: true, system: true);
            $this->attribute($type, 'description', TranslatedText::class, 'Beschreibung', 'Description', 'main', $baseGroup->id, richtext: true, position: 2);
        }

        $group = AttributeGroup::query()->updateOrCreate(
            ['handle' => 'game_details'],
            ['attributable_type' => $productMorph, 'name' => ['de' => 'Spieldetails', 'en' => 'Game details'], 'position' => 2],
        );

        $gameAttributes = [];
        $bookAttributes = [];
        $position = 3;

        foreach (self::PRODUCT_ATTRIBUTES as $handle => [$type, $de, $en, $forGame, $forBook]) {
            $attribute = $this->attribute($productMorph, $handle, $type, $de, $en, 'main', $group->id, position: $position++);
            if ($forGame) {
                $gameAttributes[] = $attribute->id;
            }
            if ($forBook) {
                $bookAttributes[] = $attribute->id;
            }
        }

        $variantGroup = AttributeGroup::query()->updateOrCreate(
            ['handle' => 'variant_details'],
            ['attributable_type' => $variantMorph, 'name' => ['de' => 'Variantendetails', 'en' => 'Variant details'], 'position' => 1],
        );
        $availableFrom = $this->attribute($variantMorph, 'available_from', Text::class, 'Erscheint am', 'Available from', 'main', $variantGroup->id);

        $systemAttributes = Attribute::query()
            ->where('attribute_type', $productMorph)
            ->whereIn('handle', ['name', 'description'])
            ->pluck('id')
            ->all();

        foreach ([self::PRODUCT_TYPE_GAME => $gameAttributes, self::PRODUCT_TYPE_BOOK => $bookAttributes] as $name => $attributeIds) {
            $productType = ProductType::query()->firstOrCreate(['name' => $name]);
            $productType->mappedAttributes()->sync([...$systemAttributes, ...$attributeIds, $availableFrom->id]);
            $this->productTypes[$name] = $productType;
        }
    }

    /**
     * @param  class-string  $type
     */
    private function attribute(
        string $attributeType,
        string $handle,
        string $type,
        string $de,
        string $en,
        string $section,
        int $groupId,
        bool $required = false,
        bool $richtext = false,
        int $position = 1,
        bool $system = false,
    ): Attribute {
        $attribute = Attribute::query()
            ->where('attribute_type', $attributeType)
            ->where('handle', $handle)
            ->first();

        if ($attribute) {
            $attribute->update(['name' => ['de' => $de, 'en' => $en]]);

            return $attribute;
        }

        return Attribute::query()->create([
            'attribute_type' => $attributeType,
            'attribute_group_id' => $groupId,
            'position' => $position,
            'name' => ['de' => $de, 'en' => $en],
            'description' => ['de' => '', 'en' => ''],
            'handle' => $handle,
            'section' => $section,
            'type' => $type,
            'required' => $required,
            'default_value' => null,
            'configuration' => $type === TranslatedText::class ? ['richtext' => $richtext] : [],
            'system' => $system,
            'searchable' => true,
            'filterable' => in_array($handle, ['players_min', 'players_max', 'age_min', 'complexity'], true),
        ]);
    }

    private function importOptions(): void
    {
        $taxonomy = $this->readJson('taxonomy.json');

        foreach ($taxonomy['options'] as $handle => $data) {
            $option = ProductOption::query()->updateOrCreate(
                ['handle' => $handle],
                ['name' => $data['name'], 'label' => $data['name'], 'shared' => true],
            );
            $this->options[$handle] = $option;

            $position = 1;
            foreach ($data['values'] as $valueHandle => $name) {
                $value = ProductOptionValue::query()
                    ->where('product_option_id', $option->id)
                    ->where('meta->handle', $valueHandle)
                    ->first() ?? new ProductOptionValue(['product_option_id' => $option->id]);

                $value->fill(['name' => $name, 'position' => $position++, 'meta' => ['handle' => $valueHandle]])->save();
                $this->optionValues[$handle][$valueHandle] = $value;
            }
        }
    }

    private function importBrands(): void
    {
        foreach ($this->readJson('brands.json') as $data) {
            $brand = Brand::query()->firstOrCreate(['name' => $data['name']]);
            $brand->setAttribute('attribute_data', collect(['description' => $this->translated($data['description'])]));
            $brand->save();
            $this->syncUrls($brand, ['de' => $data['handle'], 'en' => $data['handle']]);
            $this->brands[$data['handle']] = $brand;
        }
    }

    private function importCategories(): void
    {
        $group = CollectionGroup::query()->where('handle', ShopSettingsSeeder::COLLECTION_GROUP)->firstOrFail();

        foreach ($this->readJson('categories.json') as $position => $data) {
            $collection = $this->findCollection($data['handle'])
                ?? new Collection(['collection_group_id' => $group->id, 'type' => 'static', 'sort' => 'custom']);

            $collection->setAttribute('attribute_data', collect([
                'name' => $this->translated($data['name']),
                'description' => $this->translated($data['description']),
            ]));
            $collection->save();

            $this->syncUrls($collection, [
                'de' => $data['handle'],
                'en' => Str::slug($data['name']['en'], '-', 'en'),
            ]);

            $this->categories[$data['handle']] = $data;
            $this->collections[$data['handle']] = $collection;
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function importProducts(): array
    {
        $products = 0;
        $variants = 0;

        foreach ($this->categories as $handle => $category) {
            $collection = $this->collections[$handle];
            $positions = [];

            foreach ($this->readJson("products/{$handle}.json") as $position => $data) {
                $product = $this->importProduct($data, $category);
                $positions[$product->id] = ['position' => $position + 1];
                $products++;
                $variants += count($data['variants']);
            }

            $collection->products()->sync($positions);
        }

        return [$products, $variants];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $category
     */
    private function importProduct(array $data, array $category): Product
    {
        $isBook = isset($data['pages']);
        $productType = $this->productTypes[$isBook ? self::PRODUCT_TYPE_BOOK : self::PRODUCT_TYPE_GAME];

        $product = ProductVariant::query()->where('sku', $data['variants'][0]['sku'])->first()?->product;
        if (! $product instanceof Product) {
            $product = new Product;
        }

        $genreLabels = fn (string $lang) => implode(', ', array_map(
            fn (string $genre) => $this->genres[$genre][$lang] ?? throw new InvalidArgumentException("Unknown genre [{$genre}]."),
            $data['genres'],
        ));

        $attributes = [
            'name' => $this->translated($data['name']),
            'short_description' => $this->translated($data['short_description']),
            'description' => $this->translated(array_map($this->paragraphs(...), $data['description'])),
            'genres' => $this->translated(['de' => $genreLabels('de'), 'en' => $genreLabels('en')]),
            'designer' => new Text($data['designer']),
            'players_min' => new Number($data['players'][0]),
            'players_max' => new Number($data['players'][1]),
            'age_min' => new Number($data['age_min']),
        ];
        foreach (['play_time_min', 'complexity', 'pages'] as $key) {
            if (isset($data[$key])) {
                $attributes[$key] = new Number($data[$key]);
            }
        }

        $product->fill([
            'product_type_id' => $productType->id,
            'brand_id' => $this->brands[$data['brand']]->id,
            'status' => 'published',
        ]);
        $product->setAttribute('attribute_data', collect($attributes));
        $product->save();

        $this->syncUrls($product, [
            'de' => Str::slug($data['name']['de'], '-', 'de'),
            'en' => Str::slug($data['name']['en'], '-', 'en'),
        ]);

        $productOptions = [];
        foreach (array_values($data['options']) as $index => $option) {
            $productOptions[$this->options[$option]->id] = ['position' => $index + 1];
        }
        $product->productOptions()->sync($productOptions);

        $taxClass = $this->taxClasses[$category['tax_class']];
        $keepVariantIds = [];

        foreach ($data['variants'] as $variantData) {
            $keepVariantIds[] = $this->importVariant($product, $variantData, $data, $taxClass)->id;
        }

        // Variants removed from the fixtures (soft delete keeps order history intact).
        ProductVariant::query()
            ->where('product_id', $product->id)
            ->whereNotIn('id', $keepVariantIds)
            ->get()
            ->each(fn (ProductVariant $variant) => $variant->delete());

        return $product;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $productData
     */
    private function importVariant(Product $product, array $data, array $productData, TaxClass $taxClass): ProductVariant
    {
        $variant = ProductVariant::query()->where('sku', $data['sku'])->first() ?? new ProductVariant;

        $variantAttributes = [];
        if (isset($data['preorder_in_days'])) {
            $variantAttributes['available_from'] = new Text(now()->addDays($data['preorder_in_days'])->toDateString());
        }

        $variant->fill([
            'product_id' => $product->id,
            'tax_class_id' => $taxClass->id,
            'sku' => $data['sku'],
            'ean' => self::ean($data['sku']),
            'gtin' => self::ean($data['sku']),
            'stock' => $data['stock'],
            'backorder' => $data['backorder'] ?? 0,
            'purchasable' => $data['purchasable'] ?? 'in_stock',
            'shippable' => true,
            'unit_quantity' => 1,
            'weight_value' => ($data['weight_g'] ?? $productData['weight_g']) / 1000,
            'weight_unit' => 'kg',
        ]);
        $variant->setAttribute('attribute_data', collect($variantAttributes));
        $variant->save();

        $valueIds = [];
        foreach ($data['options'] as $option => $value) {
            $valueIds[] = $this->optionValues[$option][$value]->id;
        }
        $variant->values()->sync($valueIds);

        Price::query()->updateOrCreate(
            [
                'priceable_type' => $variant->getMorphClass(),
                'priceable_id' => $variant->id,
                'currency_id' => $this->currency->id,
                'customer_group_id' => null,
                'min_quantity' => 1,
            ],
            [
                'price' => $this->cents($data['price']),
                'compare_price' => isset($data['compare_price']) ? $this->cents($data['compare_price']) : null,
            ],
        );

        return $variant;
    }

    /**
     * Categories have no handle column: find them by their German slug.
     */
    private function findCollection(string $slug): ?Collection
    {
        $element = Url::query()
            ->where('element_type', Collection::morphName())
            ->where('language_id', $this->languages['de']->id)
            ->where('slug', $slug)
            ->first()
            ?->element;

        return $element instanceof Collection ? $element : null;
    }

    /**
     * @param  array<string, string>  $values  language code => text
     */
    private function translated(array $values): TranslatedText
    {
        return new TranslatedText(collect($values));
    }

    /**
     * One default URL per language, slugs transliterated per language
     * (German: ü => ue, ß => ss).
     *
     * @param  array<string, string>  $slugs
     */
    private function syncUrls(Model $model, array $slugs): void
    {
        foreach ($slugs as $lang => $slug) {
            $languageId = $this->languages[$lang]->id;

            Url::query()
                ->where('element_type', $model->getMorphClass())
                ->where('element_id', $model->getKey())
                ->where('language_id', $languageId)
                ->where('slug', '!=', $slug)
                ->delete();

            Url::query()->updateOrCreate(
                [
                    'element_type' => $model->getMorphClass(),
                    'element_id' => $model->getKey(),
                    'language_id' => $languageId,
                ],
                ['slug' => $slug, 'default' => true],
            );
        }
    }

    private function paragraphs(string $text): string
    {
        return collect(preg_split('/\n{2,}/', trim($text)) ?: [])
            ->map(fn (string $paragraph) => '<p>'.nl2br(e($paragraph), false).'</p>')
            ->implode('');
    }

    private function cents(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /**
     * @return array<mixed>
     */
    private function readJson(string $file): array
    {
        $contents = file_get_contents("{$this->path}/{$file}");

        if ($contents === false) {
            throw new InvalidArgumentException("Cannot read catalog file [{$file}].");
        }

        return json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    }
}
