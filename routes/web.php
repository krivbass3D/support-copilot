<?php

use App\Http\Controllers\Shop\AccountController;
use App\Http\Controllers\Shop\HelpController;
use App\Http\Controllers\Shop\HomeController;
use App\Http\Controllers\Shop\PlaceholderController;
use App\Http\Controllers\Shop\ProductController;
use App\Http\Controllers\Shop\SitemapController;
use App\Http\Middleware\SetLocale;
use App\Livewire\Shop\CategoryPage;
use App\Livewire\Shop\LoginForm;
use App\Livewire\Shop\OrderLookupForm;
use App\Livewire\Shop\SearchPage;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'redirect'])->name('home');
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('media/placeholder/{locale}/{id}.svg', PlaceholderController::class)
    ->whereIn('locale', LocalizedUrl::locales())
    ->whereNumber('id')
    ->name('placeholder');

// Storefront per locale: /de/kategorie/..., /en/category/... (route names "de.category", "en.category").
foreach (LocalizedUrl::locales() as $locale) {
    $segment = fn (string $key) => LocalizedUrl::segment($key, $locale);
    $help = (string) config("shop.help.url_prefix.{$locale}");

    Route::prefix($locale)
        ->name("{$locale}.")
        ->middleware(SetLocale::class.':'.$locale)
        ->group(function () use ($segment, $help) {
            Route::get('/', [HomeController::class, 'show'])->name('home');
            Route::get($segment('category').'/{slug}', CategoryPage::class)->name('category');
            Route::get($segment('product').'/{slug}', [ProductController::class, 'show'])->name('product');
            Route::get($segment('search'), SearchPage::class)->name('search');
            Route::get($help, [HelpController::class, 'index'])->name('help.index');
            Route::get($help.'/{slug}', [HelpController::class, 'show'])->name('help.show');
            Route::get($segment('order-status'), OrderLookupForm::class)->name('order-status');

            Route::get($segment('login'), LoginForm::class)->middleware('guest')->name('login');

            Route::middleware('auth')->group(function () use ($segment) {
                Route::post($segment('logout'), [AccountController::class, 'logout'])->name('logout');
                Route::get($segment('account'), [AccountController::class, 'index'])->name('account');
                Route::get($segment('account').'/'.$segment('orders').'/{reference}', [AccountController::class, 'order'])->name('account.order');
            });
        });
}
