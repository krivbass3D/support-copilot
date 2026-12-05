<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Shop\Catalog\Availability;
use App\Shop\Catalog\CatalogQuery;
use App\Shop\Catalog\ProductView;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Contracts\View\View;
use Lunar\Models\ProductVariant;

class ProductController extends Controller
{
    public function show(CatalogQuery $catalog, string $slug): View
    {
        $locale = app()->getLocale();
        $product = $catalog->productBySlug($slug, $locale);

        abort_if($product === null, 404);

        $view = new ProductView($product);
        $category = $view->category();

        $variants = $view->variants()->map(fn (ProductVariant $variant) => [
            'sku' => (string) $variant->sku,
            'ean' => (string) $variant->ean,
            'label' => ProductView::variantLabel($variant),
            'price' => ProductView::variantPrice($variant),
            'compare_price' => ProductView::variantComparePrice($variant),
            'availability' => Availability::of($variant),
        ])->all();

        $categoryUrl = $category ? LocalizedUrl::route('category', ['slug' => (string) LocalizedUrl::slug($category, $locale)]) : null;

        return view('shop.product', [
            'product' => $view,
            'variants' => $variants,
            'category' => $category,
            'categoryUrl' => $categoryUrl,
            'related' => ProductView::many($catalog->related($product)),
            'alternates' => $view->alternates(),
            'jsonLd' => $this->jsonLd($view, $variants, $category?->translateAttribute('name'), $categoryUrl),
        ]);
    }

    /**
     * schema.org Product + BreadcrumbList.
     *
     * @param  list<array{sku: string, ean: string, label: string, price: int, compare_price: int|null, availability: Availability}>  $variants
     * @return list<array<string, mixed>>
     */
    private function jsonLd(ProductView $product, array $variants, mixed $categoryName, ?string $categoryUrl): array
    {
        $breadcrumbs = [['name' => config('shop.name'), 'item' => LocalizedUrl::route('home')]];
        if ($categoryUrl !== null) {
            $breadcrumbs[] = ['name' => (string) $categoryName, 'item' => $categoryUrl];
        }
        $breadcrumbs[] = ['name' => $product->name(), 'item' => $product->url()];

        return [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                'name' => $product->name(),
                'description' => $product->shortDescription(),
                'image' => $product->imageUrl(),
                'sku' => $variants[0]['sku'] ?? null,
                'brand' => ['@type' => 'Brand', 'name' => $product->brandName()],
                'offers' => array_map(fn (array $variant) => [
                    '@type' => 'Offer',
                    'sku' => $variant['sku'],
                    'gtin13' => $variant['ean'],
                    'price' => number_format($variant['price'] / 100, 2, '.', ''),
                    'priceCurrency' => 'EUR',
                    'availability' => $variant['availability']->schemaOrg(),
                    'url' => $product->url(),
                ], $variants),
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(fn (array $crumb, int $index) => [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'name' => $crumb['name'],
                    'item' => $crumb['item'],
                ], $breadcrumbs, array_keys($breadcrumbs)),
            ],
        ];
    }
}
