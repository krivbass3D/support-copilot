<?php

namespace Krivbass3d\SupportCopilot\Events;

use Krivbass3d\SupportCopilot\Models\Conversation;

/**
 * A conversation entered the operator queue (not fired again while it is open).
 */
final readonly class HandoffCreated
{
    public function __construct(public Conversation $conversation) {}
}
