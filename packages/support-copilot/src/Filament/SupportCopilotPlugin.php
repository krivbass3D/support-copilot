<?php

namespace Krivbass3d\SupportCopilot\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource;
use Krivbass3d\SupportCopilot\Filament\Resources\RequestLogResource;

/**
 * Adds the handoff queue ("Support requests") and the request log to a Filament panel, e.g.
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
    }

    public function boot(Panel $panel): void {}
}
