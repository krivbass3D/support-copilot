<?php

namespace App\Shop\Catalog;

use App\Shop\Support\LocalizedUrl;
use App\Shop\Support\Money;
use Illuminate\Support\Collection as SupportCollection;
use Lunar\Models\Brand;
use Lunar\Models\Collection;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

/**
 * Storefront view of a Lunar product in the current locale.
 *
 * Expects the relations from CatalogQuery::WITH to be loaded.
 */
final class ProductView
{
    private ?Availability $availability = null;

    public function __construct(public readonly Product $product) {}

    /**
     * @param  iterable<Product>  $products
     * @return list<self>
     */
    public static function many(iterable $products): array
    {
        $views = [];
        foreach ($products as $product) {
            $views[] = new self($product);
        }

        return $views;
    }

    public function id(): int
    {
        return (int) $this->product->getKey();
    }

    public function name(): string
    {
        return (string) $this->product->translateAttribute('name');
    }

    public function shortDescription(): string
    {
        return (string) $this->product->translateAttribute('short_description');
    }

    /**
     * Description HTML (paragraphs, escaped on import).
     */
    public function descriptionHtml(): string
    {
        return (string) $this->product->translateAttribute('description');
    }

    public function attribute(string $handle): mixed
    {
        return $this->product->translateAttribute($handle);
    }

    public function url(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $slug = LocalizedUrl::slug($this->product, $locale);

        return $slug === null ? null : LocalizedUrl::route('product', ['slug' => $slug], $locale);
    }

    /**
     * @return array<string, string> locale => URL
     */
    public function alternates(): array
    {
        return array_filter(array_combine(
            LocalizedUrl::locales(),
            array_map(fn (string $locale) => $this->url($locale), LocalizedUrl::locales()),
        ));
    }

    public function imageUrl(?string $locale = null): string
    {
        return route('placeholder', ['locale' => $locale ?? app()->getLocale(), 'id' => $this->id()]);
    }

    public function brandName(): ?string
    {
        $brand = $this->product->getRelationValue('brand');

        return $brand instanceof Brand ? (string) $brand->name : null;
    }

    public function category(): ?Collection
    {
        $category = $this->product->getRelationValue('collections')?->first();

        return $category instanceof Collection ? $category : null;
    }

    /**
     * Category handle = German slug of the category (see categories.json).
     */
    public function categoryHandle(): string
    {
        $category = $this->category();

        return $category ? (string) LocalizedUrl::slug($category, 'de') : '';
    }

    /**
     * @return SupportCollection<int, ProductVariant>
     */
    public function variants(): SupportCollection
    {
        /** @var SupportCollection<int, ProductVariant> */
        return $this->product->getRelationValue('variants') ?? collect();
    }

    public function availability(): Availability
    {
        return $this->availability ??= Availability::best($this->variants());
    }

    /**
     * Lowest gross price of all variants in cents.
     */
    public function price(): int
    {
        return (int) $this->variants()->map(fn (ProductVariant $variant) => self::variantPrice($variant))->filter()->min();
    }

    /**
     * Previous price of the cheapest variant, if it is on sale.
     */
    public function comparePrice(): ?int
    {
        $cheapest = $this->variants()->sortBy(fn (ProductVariant $variant) => self::variantPrice($variant))->first();

        return $cheapest ? self::variantComparePrice($cheapest) : null;
    }

    public function hasPriceRange(): bool
    {
        return $this->variants()->map(fn (ProductVariant $variant) => self::variantPrice($variant))->unique()->count() > 1;
    }

    public function formattedPrice(): string
    {
        return Money::format($this->price());
    }

    public static function variantPrice(ProductVariant $variant): int
    {
        $price = self::basePrice($variant);

        return $price ? Money::cents($price->price) : 0;
    }

    public static function variantComparePrice(ProductVariant $variant): ?int
    {
        $compare = Money::cents(self::basePrice($variant)?->compare_price);

        return $compare > self::variantPrice($variant) ? $compare : null;
    }

    /**
     * Option labels of a variant in the current locale, e.g. "Deutsch, Deluxe".
     */
    public static function variantLabel(ProductVariant $variant): string
    {
        return $variant->getOption();
    }

    private static function basePrice(ProductVariant $variant): ?Price
    {
        foreach ($variant->prices as $price) {
            if ($price instanceof Price && $price->customer_group_id === null && (int) $price->min_quantity === 1) {
                return $price;
            }
        }

        return null;
    }
}
