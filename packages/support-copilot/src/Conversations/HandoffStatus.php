<?php

namespace Krivbass3d\SupportCopilot\Conversations;

enum HandoffStatus: string
{
    /** The customer asked for a human; nobody has taken it yet. */
    case Open = 'open';

    /** An operator took it or replied. */
    case InProgress = 'in_progress';

    /** Done; the customer can ask again, which opens it again. */
    case Resolved = 'resolved';

    public function label(): string
    {
        return (string) __('support-copilot::admin.status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'danger',
            self::InProgress => 'warning',
            self::Resolved => 'success',
        };
    }
}
