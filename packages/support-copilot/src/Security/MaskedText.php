<?php

namespace Krivbass3d\SupportCopilot\Security;

/**
 * Text with personal data replaced by placeholders like [EMAIL].
 */
final readonly class MaskedText
{
    /**
     * @param  array<string, int>  $counts  placeholder type => replacements
     * @param  list<string>  $values  the original values that were replaced (never logged)
     */
    public function __construct(
        public string $text,
        public array $counts = [],
        public array $values = [],
    ) {}

    public function changed(): bool
    {
        return $this->counts !== [];
    }
}
