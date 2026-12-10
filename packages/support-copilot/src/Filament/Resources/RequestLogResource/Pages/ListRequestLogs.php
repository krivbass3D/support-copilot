<?php

namespace Krivbass3d\SupportCopilot\Filament\Resources\RequestLogResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Krivbass3d\SupportCopilot\Filament\Resources\RequestLogResource;
use Krivbass3d\SupportCopilot\Filament\Widgets\QualityStatsWidget;
use Krivbass3d\SupportCopilot\Filament\Widgets\UsageStatsWidget;

class ListRequestLogs extends ListRecords
{
    protected static string $resource = RequestLogResource::class;

    protected function getHeaderWidgets(): array
    {
        return [UsageStatsWidget::class, QualityStatsWidget::class];
    }
}
