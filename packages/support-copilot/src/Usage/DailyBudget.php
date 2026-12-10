<?php

namespace Krivbass3d\SupportCopilot\Usage;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Krivbass3d\SupportCopilot\Events\BudgetExceeded;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Throwable;

/**
 * Daily spending limit for the public demo: once today's estimated cost in
 * the request log reaches the limit, the assistant answers without search
 * and model until midnight (limits.budget_timezone). 0 = no limit. Eval
 * runs do not count.
 *
 * A request's cost is known only after the answer, so a request first
 * reserves "budget_reserve_eur" in a per-day counter in the cache (atomic
 * increment) and is refused when spent + all open reservations would pass
 * the limit. RequestLogger releases the reservation once the real cost is
 * in the log. Parallel requests can then overshoot only by what a single
 * request costs above its reservation. A reservation that is never released
 * (a crash between answer and log) expires with the day's counter.
 *
 * One instance per request / console command (scoped): it remembers the
 * reservation of the current answer.
 */
class DailyBudget
{
    private const HOLD_KEY = 'support-copilot:budget:held:';

    private int $heldMicros = 0;

    private ?string $heldDay = null;

    public function __construct(
        private readonly float $limitEur,
        private readonly float $reserveEur = 0.0,
        private readonly ?Repository $cache = null,
    ) {}

    public function __destruct()
    {
        $this->release();
    }

    public function enabled(): bool
    {
        return $this->limitEur > 0;
    }

    public function limit(): float
    {
        return $this->limitEur;
    }

    public function spentToday(): float
    {
        return (float) RequestLog::query()->production()->today()->sum('cost_eur');
    }

    public function exceeded(): bool
    {
        return $this->enabled() && $this->spentToday() >= $this->limitEur;
    }

    /**
     * Reserves the estimated cost of one answer. False (and nothing held)
     * when today's spending plus all open reservations would pass the limit.
     */
    public function reserve(): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        $this->release();

        $micros = (int) round(max(0.0, $this->reserveEur) * 1_000_000);

        if ($micros === 0) {
            return ! $this->exceeded();
        }

        $day = $this->day();

        try {
            $held = $this->hold($day, $micros);
        } catch (Throwable $e) {
            // Without the cache the limit still holds, only not atomically.
            Log::warning('Support copilot: budget reservation failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return ! $this->exceeded();
        }

        if ($this->spentToday() + $held / 1_000_000 > $this->limitEur) {
            $this->release();

            return false;
        }

        return true;
    }

    /**
     * Gives the current reservation back (the real cost is in the log now,
     * or the answer stopped). Safe to call more than once.
     */
    public function release(): void
    {
        if ($this->heldMicros === 0 || $this->heldDay === null) {
            return;
        }

        $micros = $this->heldMicros;
        $day = $this->heldDay;
        $this->heldMicros = 0;
        $this->heldDay = null;

        try {
            $this->store()->decrement(self::HOLD_KEY.$day, $micros);
        } catch (Throwable $e) {
            Log::warning('Support copilot: budget release failed', ['exception' => $e::class, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Fires BudgetExceeded for the first refused question of the day.
     */
    public function announceExceeded(): void
    {
        rescue(function () {
            $end = Carbon::now(RequestLog::dayTimezone())->endOfDay();

            if ($this->store()->add('support-copilot:budget:announced:'.$this->day(), true, $end)) {
                event(new BudgetExceeded($this->limitEur));
            }
        });
    }

    /** Open reservations of today in EUR (all requests). */
    public function heldToday(): float
    {
        return max(0, (int) $this->store()->get(self::HOLD_KEY.$this->day(), 0)) / 1_000_000;
    }

    /** Adds the reservation to the day's counter and returns the new total (micro-EUR). */
    private function hold(string $day, int $micros): int
    {
        $key = self::HOLD_KEY.$day;
        $store = $this->store();

        // Some stores (database) do not increment a missing key; add() is atomic.
        $store->add($key, 0, Carbon::now(RequestLog::dayTimezone())->endOfDay()->addHour());
        $held = $store->increment($key, $micros);

        $this->heldMicros = $micros;
        $this->heldDay = $day;

        return is_int($held) ? $held : $micros;
    }

    private function day(): string
    {
        return Carbon::now(RequestLog::dayTimezone())->toDateString();
    }

    private function store(): Repository
    {
        return $this->cache ?? Cache::store();
    }
}
