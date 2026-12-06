<?php

namespace App\Providers;

use App\Shop\Catalog\CatalogQuery;
use App\Shop\Help\HelpRepository;
use App\Shop\Knowledge\HelpKnowledgeSource;
use App\Shop\Knowledge\ProductKnowledgeSource;
use App\Shop\Knowledge\ShopProductFacts;
use App\Shop\Orders\DemoDhlTracking;
use App\Shop\Orders\ShopOrderGateway;
use App\Shop\Support\LocalizedUrl;
use Filament\Panel;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Krivbass3d\SupportCopilot\Answering\ProductFacts;
use Krivbass3d\SupportCopilot\Filament\SupportCopilotPlugin;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;
use Lunar\Admin\Support\Facades\LunarPanel;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The Support-Copilot handoff queue lives in the Lunar admin panel.
        LunarPanel::panel(fn (Panel $panel) => $panel->plugin(SupportCopilotPlugin::make()))->register();

        // Parsed Markdown is cached inside the repository for the request.
        $this->app->singleton(HelpRepository::class, fn () => HelpRepository::fromConfig());

        // Knowledge sources for the Support-Copilot retrieval index.
        $this->app->tag([HelpKnowledgeSource::class, ProductKnowledgeSource::class], SourceRegistry::TAG);

        // Live prices and availability for the assistant's answers.
        $this->app->bind(ProductFacts::class, ShopProductFacts::class);

        // Orders and DHL tracking (mock) for the assistant's order tools.
        $this->app->bind(OrderGateway::class, ShopOrderGateway::class);
        $this->app->bind(TrackingProvider::class, DemoDhlTracking::class);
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
