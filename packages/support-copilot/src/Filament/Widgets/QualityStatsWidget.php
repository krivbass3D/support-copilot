<?php

namespace Krivbass3d\SupportCopilot\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Krivbass3d\SupportCopilot\Usage\QualityStats;

/**
 * Assistant quality over the last 7 days (30 days below each figure):
 * deflection, unanswered share, cost per answer, customer ratings.
 */
class QualityStatsWidget extends StatsOverviewWidget
{
    public const DAYS = 7;

    public const LONG_DAYS = 30;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '300s';

    protected function getHeading(): ?string
    {
        return __('support-copilot::admin.quality.heading', ['days' => self::DAYS]);
    }

    protected function getStats(): array
    {
        $stats = app(QualityStats::class);
        $week = $stats->last(self::DAYS);
        $month = $stats->last(self::LONG_DAYS);

        $percent = fn (?float $share) => $share === null ? '—' : (int) round($share * 100).' %';
        $euro = fn (?float $cost) => $cost === null ? '—' : number_format($cost, 5, ',', '.').' €';
        $long = fn (string $value) => __('support-copilot::admin.quality.long', ['days' => self::LONG_DAYS, 'value' => $value]);

        return [
            Stat::make(__('support-copilot::admin.quality.deflection'), $percent($week['deflection']))
                ->description($long($percent($month['deflection'])))
                ->color('success'),
            Stat::make(__('support-copilot::admin.quality.unanswered'), $percent($week['unanswered']))
                ->description($long($percent($month['unanswered'])))
                ->color(($week['unanswered'] ?? 0) >= 0.2 ? 'warning' : 'gray'),
            Stat::make(__('support-copilot::admin.quality.cost'), $euro($week['avg_cost']))
                ->description($long($euro($month['avg_cost']))),
            Stat::make(__('support-copilot::admin.quality.satisfaction'), $percent($week['satisfaction']))
                ->description(__('support-copilot::admin.quality.ratings', ['up' => $week['up'], 'down' => $week['down'], 'rated' => $percent($week['rated'])]))
                ->color(($week['satisfaction'] ?? 1) < 0.7 ? 'warning' : 'success'),
        ];
    }
}
