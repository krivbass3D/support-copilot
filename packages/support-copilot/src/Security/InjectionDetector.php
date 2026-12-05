<?php

namespace Krivbass3d\SupportCopilot\Security;

/**
 * Rates how likely a text tries to override the assistant's instructions.
 * The default is a rule-based detector; an LLM classifier can be bound instead.
 */
interface InjectionDetector
{
    public function inspect(string $text): InjectionVerdict;
}
