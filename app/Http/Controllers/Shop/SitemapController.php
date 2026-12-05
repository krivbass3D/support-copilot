<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Shop\Catalog\CatalogQuery;
use App\Shop\Catalog\ProductView;
use App\Shop\Help\HelpRepository;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Http\Response;

/**
 * sitemap.xml with hreflang alternates for every page.
 */
class SitemapController extends Controller
{
    public function __invoke(CatalogQuery $catalog, HelpRepository $help): Response
    {
        /** @var list<array<string, string>> $entries locale => URL */
        $entries = [LocalizedUrl::alternates('home'), LocalizedUrl::alternates('help.index')];

        foreach ($catalog->categories() as $category) {
            $urls = [];
            foreach (LocalizedUrl::locales() as $locale) {
                $slug = LocalizedUrl::slug($category, $locale);
                if ($slug !== null) {
                    $urls[$locale] = LocalizedUrl::route('category', ['slug' => $slug], $locale);
                }
            }
            $entries[] = $urls;
        }

        foreach ($catalog->products()->get() as $product) {
            $entries[] = (new ProductView($product))->alternates();
        }

        foreach ($help->keys() as $key) {
            $urls = [];
            foreach (LocalizedUrl::locales() as $locale) {
                $urls[$locale] = url($help->page($key, $locale)->path);
            }
            $entries[] = $urls;
        }

        return response()
            ->view('shop.sitemap', ['entries' => array_filter($entries)])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
