<?php

namespace Krivbass3d\SupportCopilot\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Usage\DailyBudget;

/**
 * Today's assistant usage: requests, share answered, estimated cost
 * against the daily budget.
 */
class UsageStatsWidget extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $today = RequestLog::query()->production()->today();
        $requests = (clone $today)->count();
        $answered = (clone $today)->where('status', AnswerStatus::Answered->value)->count();
        $budget = app(DailyBudget::class);
        $spent = $budget->spentToday();

        $cost = Stat::make(__('support-copilot::admin.usage.cost_today'), number_format($spent, 4, ',', '.').' €');

        if ($budget->enabled()) {
            $share = (int) round($spent / $budget->limit() * 100);
            $cost = $cost
                ->description(__('support-copilot::admin.usage.of_budget', ['percent' => $share, 'limit' => number_format($budget->limit(), 2, ',', '.')]))
                ->color(match (true) {
                    $share >= 100 => 'danger',
                    $share >= 80 => 'warning',
                    default => 'success',
                });
        } else {
            $cost = $cost->description(__('support-copilot::admin.usage.no_budget'));
        }

        return [
            Stat::make(__('support-copilot::admin.usage.requests_today'), (string) $requests),
            Stat::make(__('support-copilot::admin.usage.answered_today'), $requests > 0 ? (int) round($answered / $requests * 100).' %' : '—'),
            $cost,
        ];
    }
}
