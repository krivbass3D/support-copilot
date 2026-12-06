<?php

namespace Krivbass3d\SupportCopilot\Usage;

use Krivbass3d\SupportCopilot\Models\RequestLog;

/**
 * Daily spending limit for the public demo: once today's estimated cost in
 * the request log reaches the limit, the assistant answers without search
 * and model until midnight (app timezone). 0 = no limit. Requests running
 * at the same time may overshoot it slightly. Eval runs do not count.
 */
class DailyBudget
{
    public function __construct(private readonly float $limitEur) {}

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
}
