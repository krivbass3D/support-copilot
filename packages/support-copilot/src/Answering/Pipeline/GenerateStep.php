<?php

namespace Krivbass3d\SupportCopilot\Answering\Pipeline;

use Illuminate\Support\Facades\Log;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerAgent;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Answering\FakeLlm;
use Krivbass3d\SupportCopilot\Conversations\Turn;
use Krivbass3d\SupportCopilot\Orders\NullOrderGateway;
use Krivbass3d\SupportCopilot\Orders\NullTrackingProvider;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;
use Krivbass3d\SupportCopilot\Search\SearchResult;
use Krivbass3d\SupportCopilot\Tools\OrderToolbox;
use Throwable;

/**
 * Generate: numbered sources in nonce-tagged blocks → the model (with order
 * tools for an identified customer) → structured answer. Stops when no model
 * is configured or fails, when the model needs an order from an anonymous
 * visitor, or when it cannot answer from the sources.
 */
final class GenerateStep implements PipelineStep
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly AnswerBuilder $answers,
        private readonly array $config,
        private readonly ?OrderGateway $orders = null,
        private readonly ?TrackingProvider $tracking = null,
    ) {}

    public function name(): string
    {
        return 'generate';
    }

    public function handle(AnswerContext $context): ?Answer
    {
        if (! $this->llmConfigured()) {
            return $this->stop($context, AnswerStatus::Unavailable, ['reason' => 'llm_not_configured']);
        }

        foreach ($context->relevant as $index => $result) {
            $context->sources[$index + 1] = Citation::fromChunk($index + 1, $result->chunk);
        }

        $context->toolbox = $toolbox = $this->toolbox($context);

        // Random per request: the model is told that only text between these
        // tags is data, and an answer containing it leaked the prompt.
        $context->nonce = bin2hex(random_bytes(6));

        $context->progress($context->customer->isAnonymous() ? 'thinking' : 'orders');

        if ($this->provider() === FakeLlm::PROVIDER) {
            $structured = (new FakeLlm)->answer($context->relevant);
            $meta = ['model' => FakeLlm::PROVIDER, 'usage' => ['input' => 0, 'output' => 0]];
        } else {
            try {
                $response = $this->agent($context->locale, $toolbox, $context->nonce)->prompt(
                    $this->prompt($context->question, $context->relevant, $context->nonce, $context->history),
                    provider: $this->config['provider'] ?? null,
                    model: $this->config['model'] ?? null,
                    timeout: (int) ($this->config['timeout'] ?? 30),
                );
            } catch (Throwable $e) {
                Log::warning('Support copilot: LLM request failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

                return $this->stop($context, AnswerStatus::Unavailable, ['reason' => 'llm_error', 'error' => $e::class, 'tools' => $toolbox->log()]);
            }

            $structured = (array) $response->structured;
            $meta = [
                'model' => $response->meta->model,
                'usage' => ['input' => $response->usage->inputTokens, 'output' => $response->usage->outputTokens],
            ];
        }

        $context->structured = $structured;

        $context->debug += $meta + [
            'tools' => $toolbox->log(),
            'raw_answer' => $this->answers->mask((string) ($structured['answer'] ?? '')),
        ];

        if (($structured['needs_order'] ?? false) && $context->customer->isAnonymous()) {
            return $this->stop($context, AnswerStatus::NeedsVerification, ['reason' => 'model_needs_order']);
        }

        // Products the customer named: their live facts are shown even when the
        // model may not talk about them ("Was kostet X?").
        $context->named = $this->namedProducts($context->question, $context->sources);

        if (! ($structured['answerable'] ?? false) || trim((string) ($structured['answer'] ?? '')) === '') {
            return $this->answers->productsOnly($context->named, $context->locale, $context->debug + ['reason' => 'model_not_answerable']);
        }

        return null;
    }

    /**
     * Sources and question, each inside tags carrying the request nonce.
     * Tag-like text inside them is removed so data cannot close a block.
     *
     * @param  list<SearchResult>  $results
     * @param  list<Turn>  $history
     */
    public function prompt(string $question, array $results, string $nonce = 'data', array $history = []): string
    {
        $conversation = '';
        $label = null;

        if ($history !== []) {
            $lines = [];
            foreach ($history as $turn) {
                $lines[] = 'Customer: '.self::stripTags($turn->question);
                $lines[] = 'Assistant: '.($turn->answer !== null ? self::stripTags($turn->answer) : '(no answer)');
            }

            $conversation = "Earlier conversation (only to understand what the question refers to, not a source):\n"
                ."<history-{$nonce}>\n".implode("\n", $lines)."\n</history-{$nonce}>\n\n";
            $label = 'Customer question (may be a follow-up to the last customer question above; keep its topic)';
        }

        $blocks = [];
        foreach ($results as $index => $result) {
            $number = $index + 1;
            $kind = isset($result->chunk->metadata['product_id']) ? 'product' : 'help page';
            $blocks[] = "[{$number}] {$result->chunk->title} ({$kind})\n".self::stripTags(trim($result->chunk->content));
        }

        $sources = $blocks === [] ? '(no matching help pages)' : implode("\n\n", $blocks);

        return $conversation
            ."Sources:\n<sources-{$nonce}>\n".$sources."\n</sources-{$nonce}>\n\n"
            .($label ?? 'Customer question').":\n<question-{$nonce}>\n".self::stripTags($question)."\n</question-{$nonce}>";
    }

    private static function stripTags(string $text): string
    {
        return (string) preg_replace('/<\/?\s*(sources?|question|history)[\w\-]*\s*>/iu', '', $text);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function stop(AnswerContext $context, AnswerStatus $status, array $extra): Answer
    {
        return $this->answers->fallback($status, $context->locale, $context->debug + $extra);
    }

    private function llmConfigured(): bool
    {
        $provider = $this->provider();

        return $provider === FakeLlm::PROVIDER || filled(config("ai.providers.{$provider}.key"));
    }

    private function provider(): string
    {
        return (string) ($this->config['provider'] ?? config('ai.default'));
    }

    private function toolbox(AnswerContext $context): OrderToolbox
    {
        $config = (array) ($this->config['orders'] ?? []);

        return new OrderToolbox(
            $this->orders ?? new NullOrderGateway,
            $this->tracking ?? new NullTrackingProvider,
            $context->customer,
            $context->locale,
            maxCalls: (int) ($config['max_tool_calls'] ?? 6),
            recentLimit: (int) ($config['recent_limit'] ?? 5),
        );
    }

    private function agent(string $locale, OrderToolbox $toolbox, string $nonce): AnswerAgent
    {
        return new AnswerAgent(
            locale: $locale,
            shopName: (string) ($this->config['shop_name'] ?? config('app.name', 'the shop')),
            temperatureValue: (float) ($this->config['temperature'] ?? 0.2),
            toolbox: $toolbox,
            toolRounds: (int) ($this->config['orders']['tool_rounds'] ?? 2),
            nonce: $nonce,
        );
    }

    /**
     * Product sources whose name appears in the question.
     *
     * @param  array<int, Citation>  $sources
     * @return list<Citation>
     */
    private function namedProducts(string $question, array $sources): array
    {
        return array_values(array_filter(
            $sources,
            fn (Citation $source) => $source->productId !== null && mb_stripos($question, $source->title) !== false,
        ));
    }
}
