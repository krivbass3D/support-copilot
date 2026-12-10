<?php

namespace Krivbass3d\SupportCopilot\Usage;

use Illuminate\Support\Carbon;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Models\Feedback;
use Krivbass3d\SupportCopilot\Models\RequestLog;

/**
 * Quality figures of real traffic (no eval runs) over the last days, for
 * the admin dashboard and the metrics page:
 *
 *   deflection   share of conversations that ended without a handoff to an operator
 *   unanswered   share of requests the assistant could not answer (not_found, unavailable)
 *   cost         estimated cost per answer
 *   satisfaction share of thumbs up among rated answers
 */
class QualityStats
{
    /** Statuses that count as "no answer": nothing found, or no model. */
    public const UNANSWERED = [AnswerStatus::NotFound, AnswerStatus::Unavailable];

    /**
     * @return array{days: int, requests: int, conversations: int, deflection: float|null, unanswered: float|null, avg_cost: float|null, up: int, down: int, satisfaction: float|null, rated: float|null}
     */
    public function last(int $days): array
    {
        $since = self::since($days);
        $requests = fn () => RequestLog::query()->customerFacing()->where('created_at', '>=', $since);

        $total = $requests()->count();
        $unanswered = $requests()->whereIn('status', array_map(fn (AnswerStatus $status) => $status->value, self::UNANSWERED))->count();
        $avgCost = $requests()->avg('cost_eur');

        $conversations = Conversation::query()->whereIn('id', $requests()->whereNotNull('conversation_id')->select('conversation_id'));
        $conversationCount = (clone $conversations)->count();
        $handedOff = (clone $conversations)->whereNotNull('handoff_requested_at')->count();

        /** @var array<string, int> $ratings */
        $ratings = Feedback::query()
            ->whereIn('request_id', $requests()->select('id'))
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating')
            ->map(fn ($count) => (int) $count)
            ->all();

        $up = $ratings[Feedback::UP] ?? 0;
        $down = $ratings[Feedback::DOWN] ?? 0;

        return [
            'days' => $days,
            'requests' => $total,
            'conversations' => $conversationCount,
            'deflection' => $conversationCount > 0 ? ($conversationCount - $handedOff) / $conversationCount : null,
            'unanswered' => $total > 0 ? $unanswered / $total : null,
            'avg_cost' => $avgCost !== null ? (float) $avgCost : null,
            'up' => $up,
            'down' => $down,
            'satisfaction' => $up + $down > 0 ? $up / ($up + $down) : null,
            'rated' => $total > 0 ? ($up + $down) / $total : null,
        ];
    }

    /** Start of the first of the last $days days (today counts), in the app timezone. */
    public static function since(int $days): Carbon
    {
        return RequestLog::startOfToday()->subDays(max(1, $days) - 1);
    }
}
