<?php

namespace Krivbass3d\SupportCopilot\Events;

use Krivbass3d\SupportCopilot\Models\Feedback;

/**
 * A customer rated an answer (fired again when they change the rating).
 */
final readonly class FeedbackGiven
{
    public function __construct(public Feedback $feedback) {}
}
