<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Shop\Catalog\CatalogQuery;
use App\Shop\Catalog\PlaceholderSvg;
use App\Shop\Catalog\ProductView;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Lunar\Models\Product;

/**
 * Product image placeholder generated on the fly (Imagick has no SVG
 * support in the container, so nothing is stored in the media library).
 */
class PlaceholderController extends Controller
{
    public function __invoke(Request $request, CatalogQuery $catalog, PlaceholderSvg $svg, string $locale, int $id): Response
    {
        $model = Product::query()->with(CatalogQuery::WITH)->find($id);

        abort_if(! $model instanceof Product || $model->status !== 'published', 404);

        app()->setLocale($locale);
        $view = new ProductView($model);
        $handle = $view->categoryHandle();

        $content = $svg->render($view->name(), (string) $view->brandName(), $catalog->categoryColor($handle), $handle);
        $etag = '"'.md5($content).'"';

        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, ['ETag' => $etag]);
        }

        return response($content, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=86400',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
