<?php

namespace Krivbass3d\SupportCopilot\Events;

/**
 * A customer's data was deleted on request (copilot:gdpr-delete). Carries
 * only the keyed e-mail hash and the counts, never the address itself.
 */
final readonly class CustomerDataErased
{
    /**
     * @param  list<int>  $userIds
     * @param  array{conversations: int, messages: int, handoffs: int, requests: int, feedback: int}  $counts
     */
    public function __construct(
        public string $emailHash,
        public array $userIds,
        public array $counts,
    ) {}
}
