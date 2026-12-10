<?php

namespace Krivbass3d\SupportCopilot\Assist;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Answering\FakeLlm;
use Krivbass3d\SupportCopilot\Conversations\MessageRole;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Models\Message;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\SearchResult;
use Krivbass3d\SupportCopilot\Usage\DailyBudget;
use Krivbass3d\SupportCopilot\Usage\RequestLogger;
use Throwable;

/**
 * Operator assist for the handoff queue: reads the conversation, looks up
 * the customer's own orders (signed-in user or verified guest order, the
 * same rule as the chat) and help sources for the open question, and asks
 * the model for a summary and a cited reply draft. Counts towards the
 * daily budget and is logged with channel "operator" (not in the
 * customer-facing quality stats).
 */
class OperatorAssistant
{
    private const MESSAGES = 30;

    private const ORDERS = 3;

    private const SOURCES = 4;

    /**
     * @param  array<string, mixed>  $config  support-copilot.llm
     */
    public function __construct(
        private readonly OrderGateway $orders,
        private readonly HybridSearch $search,
        private readonly RequestLogger $logger,
        private readonly array $config = [],
        private readonly ?DailyBudget $budget = null,
    ) {}

    public function draft(Conversation $conversation): OperatorDraft
    {
        /** @var list<Message> $messages */
        $messages = $conversation->messages()->reorder('id', 'desc')->limit(self::MESSAGES)->get()->reverse()->values()->all();
        $customerText = $this->customerText($conversation, $messages);
        $orders = $this->ordersOf($conversation, $customerText);
        $results = $customerText !== '' ? $this->sources($customerText, $conversation->locale) : [];
        $sources = array_map(fn (SearchResult $result, int $index) => Citation::fromChunk($index + 1, $result->chunk), $results, array_keys($results));
        $fallbackSummary = Str::limit($customerText, 300);

        if ($this->provider() === FakeLlm::PROVIDER) {
            $fake = (new FakeLlm)->answer($results);

            return new OperatorDraft($fallbackSummary, (string) $fake['answer'], $sources, $orders, 'fake');
        }

        if (! filled(config("ai.providers.{$this->provider()}.key"))) {
            return new OperatorDraft($fallbackSummary, '', $sources, $orders, 'no_model');
        }

        if ($this->budget !== null && ! $this->budget->reserve()) {
            return new OperatorDraft($fallbackSummary, '', $sources, $orders, 'budget');
        }

        $this->logger->begin();
        $nonce = bin2hex(random_bytes(6));

        try {
            $response = (new DraftAgent((string) ($this->config['shop_name'] ?? config('app.name', 'the shop')), $nonce))->prompt(
                $this->prompt($conversation, $messages, $orders, $results, $nonce),
                provider: $this->config['provider'] ?? null,
                model: $this->config['model'] ?? null,
                timeout: (int) ($this->config['timeout'] ?? 30),
            );
        } catch (Throwable $e) {
            $this->budget?->release();
            Log::warning('Support copilot: operator draft failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return new OperatorDraft($fallbackSummary, '', $sources, $orders, 'error');
        }

        $structured = (array) $response->structured;
        $draft = new OperatorDraft(
            trim((string) ($structured['summary'] ?? '')) ?: $fallbackSummary,
            $this->withoutUnknownMarkers(trim((string) ($structured['reply'] ?? '')), count($sources), count($orders)),
            $sources,
            $orders,
        );

        $this->logger->record('operator draft', new Answer(AnswerStatus::Answered, $draft->reply, $conversation->locale, debug: [
            'customer' => 'operator',
            'reason' => 'operator_draft',
            'model' => $response->meta->model,
            'usage' => ['input' => $response->usage->inputTokens, 'output' => $response->usage->outputTokens],
        ]), RequestLog::CHANNEL_OPERATOR, $conversation->id);

        return $draft;
    }

    /**
     * @param  list<Message>  $messages
     */
    private function customerText(Conversation $conversation, array $messages): string
    {
        $questions = array_map(
            fn (Message $message) => $message->content,
            array_values(array_filter($messages, fn (Message $message) => $message->role === MessageRole::User)),
        );

        return trim(implode("\n", array_slice(array_filter([...$questions, (string) $conversation->handoff_note]), -3)));
    }

    /**
     * Only orders the conversation's customer may see in the chat.
     *
     * @return list<OrderSummary>
     */
    private function ordersOf(Conversation $conversation, string $text): array
    {
        $customer = match (true) {
            $conversation->user_id !== null => CustomerContext::user($conversation->user_id),
            $conversation->order_reference !== null => CustomerContext::guestOrder($conversation->order_reference),
            default => CustomerContext::anonymous(),
        };

        if ($customer->isAnonymous()) {
            return [];
        }

        try {
            $found = [];
            foreach ([...$this->orders->referencesIn($text), ...array_filter([$conversation->order_reference])] as $reference) {
                $order = $this->orders->find($reference, $customer, $conversation->locale);
                if ($order !== null) {
                    $found[$order->reference] = $order;
                }
            }

            if ($found === [] && $customer->isUser()) {
                foreach ($this->orders->recent($customer, self::ORDERS, $conversation->locale) as $order) {
                    $found[$order->reference] = $order;
                }
            }

            return array_slice(array_values($found), 0, self::ORDERS);
        } catch (Throwable $e) {
            Log::warning('Support copilot: operator draft order lookup failed', ['exception' => $e::class]);

            return [];
        }
    }

    /**
     * @return list<SearchResult>
     */
    private function sources(string $text, string $locale): array
    {
        try {
            return $this->search->search(Str::limit($text, 500, ''), $locale, self::SOURCES);
        } catch (Throwable $e) {
            Log::warning('Support copilot: operator draft search failed', ['exception' => $e::class]);

            return [];
        }
    }

    /**
     * @param  list<Message>  $messages
     * @param  list<OrderSummary>  $orders
     * @param  list<SearchResult>  $results
     */
    public function prompt(Conversation $conversation, array $messages, array $orders, array $results, string $nonce): string
    {
        $lines = [];
        foreach ($messages as $message) {
            $who = match ($message->role) {
                MessageRole::User => 'Customer',
                MessageRole::Assistant => 'Assistant',
                MessageRole::Operator => 'Operator',
            };
            $lines[] = $who.': '.self::stripTags($message->content);
        }
        if (filled($conversation->handoff_note)) {
            $lines[] = 'Customer note to the team: '.self::stripTags((string) $conversation->handoff_note);
        }

        $orderBlocks = [];
        foreach ($orders as $index => $order) {
            $orderBlocks[] = '[O'.($index + 1).'] '.json_encode($order->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $sourceBlocks = [];
        foreach ($results as $index => $result) {
            $sourceBlocks[] = '['.($index + 1)."] {$result->chunk->title}\n".self::stripTags(trim($result->chunk->content));
        }

        return "Conversation (shop locale {$conversation->locale}):\n<conversation-{$nonce}>\n".implode("\n", $lines)."\n</conversation-{$nonce}>\n\n"
            ."Orders:\n<orders-{$nonce}>\n".($orderBlocks === [] ? '(no order data)' : implode("\n", $orderBlocks))."\n</orders-{$nonce}>\n\n"
            ."Sources:\n<sources-{$nonce}>\n".($sourceBlocks === [] ? '(no matching help pages)' : implode("\n\n", $sourceBlocks))."\n</sources-{$nonce}>";
    }

    /** Drops markers that point at no source or order. */
    private function withoutUnknownMarkers(string $reply, int $sources, int $orders): string
    {
        return (string) preg_replace_callback('/\s*\[(O?)(\d+)\]/u', function (array $match) use ($sources, $orders) {
            $max = $match[1] === 'O' ? $orders : $sources;

            return (int) $match[2] >= 1 && (int) $match[2] <= $max ? $match[0] : '';
        }, $reply);
    }

    private function provider(): string
    {
        return (string) ($this->config['provider'] ?? config('ai.default'));
    }

    private static function stripTags(string $text): string
    {
        return (string) preg_replace('/<\/?\s*(sources?|conversation|orders?)[\w\-]*\s*>/iu', '', $text);
    }
}
