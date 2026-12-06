<?php

namespace Krivbass3d\SupportCopilot\Usage;

/**
 * Collects the embedding tokens of the current request (the LLM reports
 * its usage in the answer). One instance per request / console command.
 */
class UsageMeter
{
    private int $embeddingTokens = 0;

    public function addEmbedding(int $tokens): void
    {
        $this->embeddingTokens += max(0, $tokens);
    }

    public function embeddingTokens(): int
    {
        return $this->embeddingTokens;
    }

    public function reset(): void
    {
        $this->embeddingTokens = 0;
    }
}
