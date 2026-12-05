<?php

namespace App\Providers;

use App\Shop\Catalog\CatalogQuery;
use App\Shop\Help\HelpRepository;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Lunar\Admin\Support\Facades\LunarPanel;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        LunarPanel::register();

        // Parsed Markdown is cached inside the repository for the request.
        $this->app->singleton(HelpRepository::class, fn () => HelpRepository::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Navigation data for the storefront layout.
        View::composer('components.layouts.shop', function ($view) {
            $view->with([
                'navCategories' => app(CatalogQuery::class)->categories(),
                'helpPages' => app(HelpRepository::class)->pages(app()->getLocale()),
                'locales' => LocalizedUrl::locales(),
            ]);
        });
    }
}
