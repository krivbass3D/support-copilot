<?php

namespace App\Shop\Catalog;

use App\Shop\Support\LocalizedUrl;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Lunar\Models\Brand;
use Lunar\Models\Collection;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Models\Url;

/**
 * Read-only catalog queries for the storefront.
 */
final class CatalogQuery
{
    /** Relations needed by ProductView. */
    public const WITH = ['urls', 'brand', 'collections.urls', 'variants.prices', 'variants.values'];

    public const PER_PAGE = 12;

    public const SORTS = ['position', 'newest', 'price_asc', 'price_desc', 'name'];

    /** Price filter: key => [min cents, max cents (exclusive) or null]. */
    public const PRICE_RANGES = [
        'under-20' => [0, 2000],
        '20-40' => [2000, 4000],
        '40-60' => [4000, 6000],
        'over-60' => [6000, null],
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $categoryFixtures = null;

    /** @var array<string, array<string, string>>|null */
    private static ?array $genreFixtures = null;

    /**
     * @return EloquentCollection<int, Collection>
     */
    public function categories(): EloquentCollection
    {
        /** @var EloquentCollection<int, Collection> $categories */
        $categories = Collection::query()
            ->whereHas('group', fn (Builder $query) => $query->where('handle', ShopSettingsSeeder::COLLECTION_GROUP))
            ->with('urls')
            ->orderBy('_lft')
            ->get();

        return $categories;
    }

    public function categoryBySlug(string $slug, string $locale): ?Collection
    {
        $element = $this->elementBySlug(Collection::morphName(), $slug, $locale);

        return $element instanceof Collection ? $element->load('urls') : null;
    }

    public function productBySlug(string $slug, string $locale): ?Product
    {
        $element = $this->elementBySlug(Product::morphName(), $slug, $locale);

        if (! $element instanceof Product || $element->status !== 'published') {
            return null;
        }

        return $element->load([...self::WITH, 'productType']);
    }

    /**
     * @return EloquentCollection<int, Brand>
     */
    public function brands(): EloquentCollection
    {
        return Brand::query()->orderBy('name')->get();
    }

    /**
     * @return array<string, string> genre key => label in the locale
     */
    public function genres(string $locale): array
    {
        self::$genreFixtures ??= $this->readJson('taxonomy.json')['genres'];

        $labels = array_map(fn (array $labels) => $labels[$locale] ?? $labels['de'], self::$genreFixtures);
        asort($labels, SORT_LOCALE_STRING);

        return $labels;
    }

    /**
     * Brand colour of a category (from categories.json).
     */
    public function categoryColor(string $handle): string
    {
        self::$categoryFixtures ??= collect($this->readJson('categories.json'))->keyBy('handle')->all();

        return (string) (self::$categoryFixtures[$handle]['color'] ?? '#4b5563');
    }

    /**
     * Published products with storefront filters.
     *
     * @param  array{category?: int|null, q?: string|null, brand?: int|null, genre?: string|null, price?: string|null, in_stock?: bool, sort?: string|null}  $filters
     * @return Builder<Product>
     */
    public function products(array $filters = []): Builder
    {
        $locale = app()->getLocale();
        $productsTable = (new Product)->getTable();
        $variantsTable = (new ProductVariant)->getTable();
        $pricesTable = (new Price)->getTable();

        $query = Product::query()
            ->select("{$productsTable}.*")
            ->where("{$productsTable}.status", 'published')
            ->with(self::WITH);

        $category = $filters['category'] ?? null;
        if ($category) {
            $query->join('lunar_collection_product as cp', 'cp.product_id', '=', "{$productsTable}.id")
                ->where('cp.collection_id', $category)
                ->addSelect('cp.position as category_position');
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function (Builder $query) use ($like, $productsTable) {
                $query->whereRaw("{$productsTable}.attribute_data->'name'->'value'->>'de' ilike ?", [$like])
                    ->orWhereRaw("{$productsTable}.attribute_data->'name'->'value'->>'en' ilike ?", [$like])
                    ->orWhereHas('variants', fn (Builder $variants) => $variants->where('sku', 'ilike', $like))
                    ->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'ilike', $like));
            });
        }

        if ($brand = ($filters['brand'] ?? null)) {
            $query->where("{$productsTable}.brand_id", $brand);
        }

        $genre = $filters['genre'] ?? null;
        $genreLabel = $genre ? ($this->genres('de')[$genre] ?? null) : null;
        if ($genreLabel !== null) {
            $query->whereRaw("{$productsTable}.attribute_data->'genres'->'value'->>'de' ilike ?", ['%'.$genreLabel.'%']);
        }

        if ($range = self::PRICE_RANGES[$filters['price'] ?? ''] ?? null) {
            [$min, $max] = $range;
            $query->whereHas('variants.prices', function (Builder $prices) use ($min, $max) {
                $prices->whereNull('customer_group_id')->where('price', '>=', $min);
                if ($max !== null) {
                    $prices->where('price', '<', $max);
                }
            });
        }

        if ($filters['in_stock'] ?? false) {
            $query->whereHas('variants', fn (Builder $variants) => $variants->where('stock', '>', 0));
        }

        $minPrice = Price::query()
            ->selectRaw("min({$pricesTable}.price)")
            ->join($variantsTable, "{$variantsTable}.id", '=', "{$pricesTable}.priceable_id")
            ->where("{$pricesTable}.priceable_type", (new ProductVariant)->getMorphClass())
            ->whereNull("{$pricesTable}.customer_group_id")
            ->whereColumn("{$variantsTable}.product_id", "{$productsTable}.id");

        $sort = in_array($filters['sort'] ?? null, self::SORTS, true) ? $filters['sort'] : 'position';

        match ($sort) {
            'newest' => $query->orderByDesc("{$productsTable}.id"),
            'price_asc' => $query->orderBy($minPrice->toBase()),
            'price_desc' => $query->orderByDesc($minPrice->toBase()),
            'name' => $query->orderByRaw("{$productsTable}.attribute_data->'name'->'value'->>?", [$locale]),
            default => $category
                ? $query->orderBy('category_position')
                : $query->orderByRaw("{$productsTable}.attribute_data->'name'->'value'->>?", [$locale]),
        };

        return $query->orderBy("{$productsTable}.id");
    }

    /**
     * Products with a previous (crossed-out) price.
     *
     * @return EloquentCollection<int, Product>
     */
    public function onSale(int $limit = 4): EloquentCollection
    {
        return $this->products()
            ->whereHas('variants.prices', fn (Builder $prices) => $prices->whereColumn('compare_price', '>', 'price'))
            ->limit($limit)
            ->get();
    }

    /**
     * Products with a variant that can be pre-ordered.
     *
     * @return EloquentCollection<int, Product>
     */
    public function preorders(int $limit = 4): EloquentCollection
    {
        return $this->products()
            ->whereHas('variants', fn (Builder $variants) => $variants->whereRaw("attribute_data->'available_from'->>'value' is not null"))
            ->limit($limit)
            ->get();
    }

    /**
     * Other products of the same category.
     *
     * @return EloquentCollection<int, Product>
     */
    public function related(Product $product, int $limit = 4): EloquentCollection
    {
        $category = $product->collections->first();

        if (! $category instanceof Collection) {
            return new EloquentCollection;
        }

        return $this->products(['category' => (int) $category->getKey()])
            ->where((new Product)->getTable().'.id', '!=', $product->getKey())
            ->limit($limit)
            ->get();
    }

    private function elementBySlug(string $type, string $slug, string $locale): mixed
    {
        return Url::query()
            ->where('element_type', $type)
            ->where('language_id', LocalizedUrl::languageId($locale))
            ->where('slug', $slug)
            ->first()
            ?->element;
    }

    /**
     * @return array<mixed>
     */
    private function readJson(string $file): array
    {
        return json_decode((string) file_get_contents(database_path("data/catalog/{$file}")), true, flags: JSON_THROW_ON_ERROR);
    }
}
