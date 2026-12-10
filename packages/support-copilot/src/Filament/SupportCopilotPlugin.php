<?php

namespace Krivbass3d\SupportCopilot\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource;
use Krivbass3d\SupportCopilot\Filament\Resources\RequestLogResource;
use Krivbass3d\SupportCopilot\Filament\Widgets\QualityStatsWidget;

/**
 * Adds the handoff queue ("Support requests"), the request log and the quality widget to a Filament panel, e.g.
 * LunarPanel::panel(fn (Panel $panel) => $panel->plugin(SupportCopilotPlugin::make())).
 * Requires filament/filament ^4 in the host app.
 */
class SupportCopilotPlugin implements Plugin
{
    public static function make(): self
    {
        return new self;
    }

    public function getId(): string
    {
        return 'support-copilot';
    }

    public function register(Panel $panel): void
    {
        $panel->resources([HandoffResource::class, RequestLogResource::class]);
        // Quality figures (deflection, unanswered, cost, ratings) on the panel dashboard.
        $panel->widgets([QualityStatsWidget::class]);
    }

    public function boot(Panel $panel): void {}
}
