<?php

namespace Krivbass3d\SupportCopilot\Usage;

/**
 * Estimated cost in EUR from token counts and the prices per million
 * tokens in config('support-copilot.usage.prices'). An estimate: the free
 * tier is not billed; cached question embeddings cost nothing.
 */
class CostCalculator
{
    /**
     * @param  array<string, mixed>  $prices  llm_input, llm_output, embedding_input (EUR per 1M tokens)
     */
    public function __construct(private readonly array $prices) {}

    public function cost(int $inputTokens, int $outputTokens, int $embeddingTokens): float
    {
        $total = $inputTokens * $this->price('llm_input')
            + $outputTokens * $this->price('llm_output')
            + $embeddingTokens * $this->price('embedding_input');

        return round($total / 1_000_000, 6);
    }

    private function price(string $key): float
    {
        return max(0.0, (float) ($this->prices[$key] ?? 0));
    }
}
