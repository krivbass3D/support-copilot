<?php

namespace Krivbass3d\SupportCopilot\Embeddings;

use Illuminate\Support\Sleep;
use Krivbass3d\SupportCopilot\Usage\UsageMeter;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Exceptions\FailoverableException;
use RuntimeException;

/**
 * Embeddings through the Laravel AI SDK, in batches, with retries when the
 * provider rate-limits (free tier) or is overloaded.
 */
class LaravelAiEmbedder implements Embedder
{
    /**
     * @param  array<string, mixed>  $documentOptions
     * @param  array<string, mixed>  $queryOptions
     */
    public function __construct(
        private readonly string $provider,
        private readonly string $modelName,
        private readonly int $dimensions,
        private readonly int $batchSize = 20,
        private readonly int $maxRetries = 3,
        private readonly int $retryDelayMs = 30000,
        private readonly array $documentOptions = [],
        private readonly array $queryOptions = [],
        private readonly ?int $queryCacheSeconds = null,
        private readonly int $batchDelayMs = 0,
        private readonly ?UsageMeter $meter = null,
    ) {}

    /** Input tokens the provider reported for the last call (0 if it reports none). */
    private int $lastTokens = 0;

    /** When the last document batch was sent (hrtime, ns), for pacing. */
    private ?int $lastBatchAt = null;

    public function enabled(): bool
    {
        return true;
    }

    public function model(): string
    {
        return "{$this->provider}/{$this->modelName}@{$this->dimensions}";
    }

    public function embedDocuments(array $texts): array
    {
        $vectors = [];

        foreach (array_chunk($texts, max(1, $this->batchSize)) as $batch) {
            $this->pace();
            array_push($vectors, ...$this->generate($batch, $this->documentOptions));
            $this->lastBatchAt = hrtime(true);
        }

        return $vectors;
    }

    /**
     * Keeps at least batchDelayMs between document batches, also across calls
     * (the indexer sends one batch per call to save progress in between).
     */
    private function pace(): void
    {
        if ($this->batchDelayMs <= 0 || $this->lastBatchAt === null) {
            return;
        }

        $elapsedMs = intdiv(hrtime(true) - $this->lastBatchAt, 1_000_000);

        if ($elapsedMs < $this->batchDelayMs) {
            Sleep::for($this->batchDelayMs - $elapsedMs)->milliseconds();
        }
    }

    public function embedQuery(string $text): array
    {
        $vector = $this->generate([$text], $this->queryOptions, $this->queryCacheSeconds)[0];

        // Only questions count towards the request's cost; Gemini may report
        // no token count, then about four characters make one token.
        $this->meter?->addEmbedding($this->lastTokens > 0 ? $this->lastTokens : (int) ceil(mb_strlen($text) / 4));

        return $vector;
    }

    /**
     * @param  list<string>  $texts
     * @param  array<string, mixed>  $options
     * @return list<list<float>>
     */
    private function generate(array $texts, array $options, ?int $cacheSeconds = null): array
    {
        $attempt = 0;

        while (true) {
            try {
                $response = Embeddings::for($texts)
                    ->dimensions($this->dimensions)
                    ->withProviderOptions($options)
                    ->when($cacheSeconds !== null, fn ($pending) => $pending->cache($cacheSeconds))
                    ->generate($this->provider, $this->modelName);

                /** @var list<list<float>> $embeddings */
                $embeddings = array_values($response->embeddings);
                $this->lastTokens = $response->usage->inputTokens;

                if (count($embeddings) !== count($texts)) {
                    throw new RuntimeException('Embeddings provider returned '.count($embeddings).' vectors for '.count($texts).' texts.');
                }

                return $embeddings;
            } catch (FailoverableException $e) {
                if (++$attempt > $this->maxRetries) {
                    throw $e;
                }

                Sleep::for($this->retryDelayMs * $attempt)->milliseconds();
            }
        }
    }
}
