<?php

namespace App\Shop\Knowledge;

use App\Shop\Catalog\CatalogQuery;
use App\Shop\Catalog\ProductView;
use Krivbass3d\SupportCopilot\Answering\ProductFact;
use Krivbass3d\SupportCopilot\Answering\ProductFacts;
use Lunar\Models\Product;

/**
 * Price and availability for the assistant, read live from Lunar — the same
 * values the product page shows.
 */
final class ShopProductFacts implements ProductFacts
{
    public function forProducts(array $productIds, string $locale): array
    {
        if ($productIds === []) {
            return [];
        }

        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $products = Product::query()
                ->with(CatalogQuery::WITH)
                ->whereKey($productIds)
                ->where('status', 'published')
                ->get()
                ->keyBy(fn (Product $product) => (int) $product->getKey());

            $facts = [];
            foreach ($productIds as $id) {
                $product = $products->get($id);
                if (! $product instanceof Product) {
                    continue;
                }

                $view = new ProductView($product);
                $availability = $view->availability();

                $facts[] = new ProductFact(
                    productId: $view->id(),
                    name: $view->name(),
                    url: $view->url($locale),
                    price: $view->formattedPrice(),
                    availability: $availability->label(),
                    availabilityStatus: $availability->status,
                );
            }

            return $facts;
        } finally {
            app()->setLocale($previous);
        }
    }
}
