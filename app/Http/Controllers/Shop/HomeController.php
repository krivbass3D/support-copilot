<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Shop\Catalog\CatalogQuery;
use App\Shop\Catalog\ProductView;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * "/" => "/de" or "/en" by the browser language (default: de).
     */
    public function redirect(Request $request): RedirectResponse
    {
        $locale = $request->getPreferredLanguage(LocalizedUrl::locales()) ?? LocalizedUrl::defaultLocale();

        return redirect()->to(LocalizedUrl::route('home', locale: $locale));
    }

    public function show(CatalogQuery $catalog): View
    {
        return view('shop.home', [
            'categories' => $catalog->categories(),
            'onSale' => ProductView::many($catalog->onSale()),
            'preorders' => ProductView::many($catalog->preorders()),
            'alternates' => LocalizedUrl::alternates('home'),
        ]);
    }
}
