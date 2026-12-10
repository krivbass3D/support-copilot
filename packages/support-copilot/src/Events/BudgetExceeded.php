<?php

namespace Krivbass3d\SupportCopilot\Events;

/**
 * The daily budget is used up and the assistant refused a question. Fired
 * once per day.
 */
final readonly class BudgetExceeded
{
    public function __construct(public float $limitEur) {}
}
