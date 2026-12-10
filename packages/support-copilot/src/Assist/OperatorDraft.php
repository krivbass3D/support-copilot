<?php

namespace Krivbass3d\SupportCopilot\Assist;

use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;

/**
 * What the copilot prepares for an operator before they answer a handoff:
 * a short summary of the conversation, the customer's orders it may show,
 * and a reply draft whose sentences cite the sources ([1]) and orders ([O1]).
 */
final readonly class OperatorDraft
{
    /**
     * @param  list<Citation>  $sources  numbered as cited in $reply
     * @param  list<OrderSummary>  $orders  numbered O1, O2 … as cited in $reply
     * @param  string|null  $notice  why there is no model draft (no key, budget, error)
     */
    public function __construct(
        public string $summary,
        public string $reply,
        public array $sources = [],
        public array $orders = [],
        public ?string $notice = null,
    ) {}

    /** The reply without citation markers, as the customer should get it. */
    public function plainReply(): string
    {
        return trim((string) preg_replace(['/\s*\[(?:\d+|O\d+)\]/u', '/[ \t]{2,}/'], ['', ' '], $this->reply));
    }
}
