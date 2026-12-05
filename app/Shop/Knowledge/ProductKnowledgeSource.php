<?php

namespace App\Shop\Knowledge;

use App\Shop\Catalog\CatalogQuery;
use App\Shop\Support\LocalizedUrl;
use Krivbass3d\SupportCopilot\Knowledge\Document;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Lunar\Models\Brand;
use Lunar\Models\Collection;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

/**
 * Published products: one document per product with its stable facts
 * (description, genres, players, age, variants).
 *
 * Price and stock are deliberately not indexed: they change, and the
 * assistant reads them live from the database by product_id.
 */
class ProductKnowledgeSource implements KnowledgeSource
{
    private const LABELS = [
        'de' => [
            'brand' => 'Verlag', 'category' => 'Kategorie', 'genres' => 'Genres', 'players' => 'Spielende', 'age' => 'Alter ab',
            'time' => 'Spieldauer', 'minutes' => 'Min.', 'complexity' => 'Komplexität', 'designer' => 'Autor/in', 'pages' => 'Seiten',
            'variants' => 'Varianten', 'sku' => 'Artikelnummer',
        ],
        'en' => [
            'brand' => 'Publisher', 'category' => 'Category', 'genres' => 'Genres', 'players' => 'Players', 'age' => 'Minimum age',
            'time' => 'Play time', 'minutes' => 'min', 'complexity' => 'Complexity', 'designer' => 'Designer', 'pages' => 'Pages',
            'variants' => 'Variants', 'sku' => 'SKU',
        ],
    ];

    public function name(): string
    {
        return 'product';
    }

    public function documents(string $locale): iterable
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $products = Product::query()
                ->where('status', 'published')
                ->with([...CatalogQuery::WITH, 'collections'])
                ->orderBy('id')
                ->get();

            foreach ($products as $product) {
                $document = $this->document($product, $locale);
                if ($document !== null) {
                    yield $document;
                }
            }
        } finally {
            app()->setLocale($previous);
        }
    }

    private function document(Product $product, string $locale): ?Document
    {
        $slug = LocalizedUrl::slug($product, $locale);
        if ($slug === null) {
            return null;
        }

        $labels = self::LABELS[$locale] ?? self::LABELS['en'];
        $name = $this->text($product, 'name', $locale);
        $brand = $product->getRelationValue('brand');
        $brandName = $brand instanceof Brand ? (string) $brand->name : null;
        $category = $product->getRelationValue('collections')?->first();
        $categoryName = $category instanceof Collection ? (string) $category->translateAttribute('name', $locale) : null;
        $genres = $this->text($product, 'genres', $locale);

        /** @var \Illuminate\Support\Collection<int, ProductVariant> $variants */
        $variants = $product->getRelationValue('variants') ?? collect();
        $variantLabels = $variants->map(fn (ProductVariant $variant) => trim($variant->getOption()))->filter()->unique()->values()->all();
        $first = $variants->first();
        $sku = $first instanceof ProductVariant ? (string) $first->sku : '';
        $baseSku = preg_replace('/-[A-Z]{2,}$/', '', $sku) ?? $sku;

        $facts = array_filter([
            $labels['brand'] => $brandName,
            $labels['category'] => $categoryName,
            $labels['genres'] => $genres,
            $labels['players'] => $this->range($product->translateAttribute('players_min'), $product->translateAttribute('players_max')),
            $labels['age'] => $this->number($product->translateAttribute('age_min')),
            $labels['time'] => ($time = $this->number($product->translateAttribute('play_time_min'))) ? "{$time} {$labels['minutes']}" : null,
            $labels['complexity'] => ($complexity = $this->number($product->translateAttribute('complexity'))) ? "{$complexity}/5" : null,
            $labels['pages'] => $this->number($product->translateAttribute('pages')),
            $labels['designer'] => $this->text($product, 'designer', $locale),
            $labels['variants'] => implode(', ', $variantLabels),
            $labels['sku'] => $baseSku,
        ], fn ($value) => $value !== null && $value !== '');

        $content = implode("\n\n", array_filter([
            $this->text($product, 'short_description', $locale),
            $this->plain($this->text($product, 'description', $locale)),
            implode("\n", array_map(fn (string $label, string $value) => "{$label}: {$value}", array_keys($facts), $facts)),
        ]));

        return new Document(
            key: $baseSku !== '' ? $baseSku : 'product-'.$product->getKey(),
            locale: $locale,
            title: $name,
            content: $content,
            url: route("{$locale}.product", ['slug' => $slug], absolute: false),
            keywords: array_values(array_filter([$name, $brandName, $categoryName, $genres])),
            metadata: ['product_id' => (int) $product->getKey(), 'sku' => $baseSku],
        );
    }

    private function text(Product $product, string $handle, string $locale): string
    {
        return trim((string) $product->translateAttribute($handle, $locale));
    }

    private function plain(string $html): string
    {
        $text = preg_replace(['/<\/p>\s*<p[^>]*>/i', '/<br\s*\/?>/i'], ["\n\n", "\n"], $html) ?? $html;

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function number(mixed $value): ?string
    {
        return is_numeric($value) && (float) $value > 0 ? (string) (int) $value : null;
    }

    private function range(mixed $min, mixed $max): ?string
    {
        $min = $this->number($min);
        $max = $this->number($max);

        return match (true) {
            $min !== null && $max !== null && $min !== $max => "{$min}–{$max}",
            $min !== null => $min,
            default => $max,
        };
    }
}
