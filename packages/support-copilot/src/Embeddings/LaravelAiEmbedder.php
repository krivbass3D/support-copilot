<?php

namespace Krivbass3d\SupportCopilot\Embeddings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Krivbass3d\SupportCopilot\Usage\UsageMeter;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Exceptions\FailoverableException;
use RuntimeException;
use Throwable;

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

    /**
     * Question vectors are cached (store from config/ai.php) under model,
     * options and the question with whitespace collapsed. A cache hit makes
     * no provider call and costs nothing.
     */
    public function embedQuery(string $text): array
    {
        $text = (string) preg_replace('/\s+/u', ' ', trim($text));
        $key = $this->queryCacheKey($text);
        $cached = $key !== null ? $this->cachedQuery($key) : null;

        if ($cached !== null) {
            return $cached;
        }

        $vector = $this->generate([$text], $this->queryOptions)[0];

        // Only questions count towards the request's cost; Gemini may report
        // no token count, then about four characters make one token.
        $this->meter?->addEmbedding($this->lastTokens > 0 ? $this->lastTokens : (int) ceil(mb_strlen($text) / 4));

        if ($key !== null) {
            $this->rememberQuery($key, $vector);
        }

        return $vector;
    }

    private function queryCacheKey(string $text): ?string
    {
        if ($this->queryCacheSeconds === null || $this->queryCacheSeconds <= 0) {
            return null;
        }

        return 'support-copilot:query-embedding:'.hash('sha256', (string) json_encode([$this->model(), $this->queryOptions, $text]));
    }

    /**
     * @return list<float>|null
     */
    private function cachedQuery(string $key): ?array
    {
        try {
            $vector = Cache::store(config('ai.caching.embeddings.store'))->get($key);
        } catch (Throwable $e) {
            Log::warning('Support copilot: query embedding cache read failed', ['exception' => $e::class]);

            return null;
        }

        return is_array($vector) && count($vector) === $this->dimensions ? array_values(array_map('floatval', $vector)) : null;
    }

    /**
     * @param  list<float>  $vector
     */
    private function rememberQuery(string $key, array $vector): void
    {
        try {
            Cache::store(config('ai.caching.embeddings.store'))->put($key, $vector, (int) $this->queryCacheSeconds);
        } catch (Throwable $e) {
            Log::warning('Support copilot: query embedding cache write failed', ['exception' => $e::class]);
        }
    }

    /**
     * @param  list<string>  $texts
     * @param  array<string, mixed>  $options
     * @return list<list<float>>
     */
    private function generate(array $texts, array $options): array
    {
        $attempt = 0;

        while (true) {
            try {
                $response = Embeddings::for($texts)
                    ->dimensions($this->dimensions)
                    ->withProviderOptions($options)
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
