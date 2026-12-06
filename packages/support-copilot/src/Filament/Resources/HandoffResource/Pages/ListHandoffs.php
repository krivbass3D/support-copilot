<?php

namespace Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource;
use Krivbass3d\SupportCopilot\Filament\Widgets\UsageStatsWidget;

class ListHandoffs extends ListRecords
{
    protected static string $resource = HandoffResource::class;

    protected function getHeaderWidgets(): array
    {
        return [UsageStatsWidget::class];
    }
}
