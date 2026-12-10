<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Models\EvalRun;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Usage\QualityStats;

/**
 * Public quality page: the latest eval run (metrics, thresholds, cases)
 * and aggregates of real traffic over the last days from the request log.
 */
class MetricsController
{
    public const LOG_DAYS = 7;

    public function __invoke(QualityStats $quality, ?string $locale = null): View
    {
        abort_unless((bool) config('support-copilot.eval.metrics_page', true), 404);

        $locales = (array) config('support-copilot.locales', ['de']);
        $locale ??= (string) ($locales[0] ?? 'de');
        App::setLocale($locale);

        return view('support-copilot::metrics', [
            'locale' => $locale,
            'locales' => $locales,
            'run' => EvalRun::latestForDisplay(),
            'log' => $this->logStats(),
            'quality' => $quality->last(self::LOG_DAYS),
            'days' => self::LOG_DAYS,
        ]);
    }

    /**
     * @return array{requests: int, answered: float|null, handoff: float|null, statuses: array<string, int>, p50: int|null, p95: int|null, avg_cost: float|null, total_cost: float}
     */
    private function logStats(): array
    {
        $since = Carbon::today()->subDays(self::LOG_DAYS - 1);
        $query = fn () => RequestLog::query()->customerFacing()->where('created_at', '>=', $since);

        $requests = $query()->count();

        /** @var array<string, int> $statuses */
        $statuses = $query()->selectRaw('status, count(*) as total')->groupBy('status')->orderByDesc('total')
            ->pluck('total', 'status')->map(fn ($total) => (int) $total)->all();

        $row = $query()->selectRaw(
            'percentile_cont(0.5) within group (order by duration_ms) as p50,'
            .' percentile_cont(0.95) within group (order by duration_ms) as p95,'
            .' avg(cost_eur) as avg_cost, coalesce(sum(cost_eur), 0) as total_cost,'
            .' sum(case when handoff_suggested then 1 else 0 end) as handoffs'
        )->toBase()->first();

        return [
            'requests' => $requests,
            'answered' => $requests > 0 ? ($statuses[AnswerStatus::Answered->value] ?? 0) / $requests : null,
            'handoff' => $requests > 0 ? (int) ($row->handoffs ?? 0) / $requests : null,
            'statuses' => $statuses,
            'p50' => isset($row->p50) ? (int) round((float) $row->p50) : null,
            'p95' => isset($row->p95) ? (int) round((float) $row->p95) : null,
            'avg_cost' => isset($row->avg_cost) ? (float) $row->avg_cost : null,
            'total_cost' => (float) ($row->total_cost ?? 0),
        ];
    }
}
