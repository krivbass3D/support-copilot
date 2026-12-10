<?php

namespace Krivbass3d\SupportCopilot\Conversations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Events\HandoffCreated;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Models\Message;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Security\PiiMasker;

/**
 * Server-side conversation history: the widget sends only a random token,
 * so it cannot forge earlier answers. Questions are stored with personal
 * data masked, answers as the customer saw them.
 */
class ConversationStore
{
    /**
     * @param  array<string, mixed>  $config  config('support-copilot.conversation')
     */
    public function __construct(
        private readonly PiiMasker $pii,
        private readonly array $config = [],
    ) {}

    /**
     * The conversation behind the token, if it exists, is not older than
     * the retention period and belongs to this customer.
     */
    public function find(?string $token, CustomerContext $customer): ?Conversation
    {
        if ($token === null || $token === '') {
            return null;
        }

        $conversation = Conversation::query()
            ->where('token_hash', Conversation::hashToken($token))
            ->where('updated_at', '>=', now()->subDays($this->retentionDays()))
            ->first();

        // A signed-in customer's conversation is never continued by someone else.
        if ($conversation?->user_id !== null && $conversation->user_id !== $customer->userId) {
            return null;
        }

        // A verified guest's conversation holds order data: it continues only
        // with the same verified order, never anonymously or with another one.
        if ($conversation?->user_id === null
            && $conversation?->order_reference !== null
            && $conversation->order_reference !== $customer->verifiedReference) {
            return null;
        }

        return $conversation;
    }

    /**
     * The existing conversation, or a new one with a new token.
     *
     * @return array{0: Conversation, 1: string}
     */
    public function open(?string $token, string $locale, CustomerContext $customer): array
    {
        $conversation = $this->find($token, $customer);

        if ($conversation !== null && $token !== null) {
            // A customer who signed in or verified an order during the chat.
            $conversation->fill(array_filter([
                'user_id' => $conversation->user_id ?? $customer->userId,
                'order_reference' => $customer->verifiedReference ?? $conversation->order_reference,
                'customer_type' => $this->customerType($customer),
                'locale' => $locale,
            ], fn ($value) => $value !== null))->save();

            return [$conversation, $token];
        }

        $token = Str::random(40);

        $conversation = Conversation::query()->create([
            'token_hash' => Conversation::hashToken($token),
            'locale' => $locale,
            'customer_type' => $this->customerType($customer),
            'user_id' => $customer->userId,
            'order_reference' => $customer->verifiedReference,
        ]);

        return [$conversation, $token];
    }

    /**
     * The last "history_turns" questions with their answers, oldest first.
     * Blocked questions are left out: they never reach the model again.
     *
     * @return list<Turn>
     */
    public function history(Conversation $conversation): array
    {
        $limit = max(0, (int) ($this->config['history_turns'] ?? 3));

        if ($limit === 0) {
            return [];
        }

        $messages = $conversation->messages()
            ->reorder('id', 'desc')
            ->whereIn('role', [MessageRole::User->value, MessageRole::Assistant->value])
            ->limit($limit * 4)
            ->get()
            ->reverse()
            ->values();

        $turns = [];
        $question = null;

        foreach ($messages as $message) {
            if ($message->role === MessageRole::User) {
                $question = $message;

                continue;
            }

            if ($question === null || $message->status === AnswerStatus::Blocked->value) {
                $question = null;

                continue;
            }

            $answered = $message->status === AnswerStatus::Answered->value;
            $sources = array_values(array_filter(array_map(
                fn ($citation) => is_array($citation) && is_string($citation['url'] ?? null) ? $citation['url'] : null,
                (array) ($message->meta['citations'] ?? []),
            )));

            $turns[] = $answered
                ? new Turn($question->content, self::withoutMarkers($message->content), $sources)
                : new Turn($question->content);
            $question = null;
        }

        return array_slice($turns, -$limit);
    }

    /**
     * Stores the question (masked) and the answer.
     */
    public function record(Conversation $conversation, string $question, Answer $answer): void
    {
        DB::transaction(function () use ($conversation, $question, $answer) {
            $conversation->messages()->create([
                'role' => MessageRole::User,
                'content' => $this->pii->mask(trim($question))->text,
                'status' => $answer->status->value,
            ]);

            $conversation->messages()->create([
                'role' => MessageRole::Assistant,
                'content' => $answer->text,
                'status' => $answer->status->value,
                'meta' => array_filter([
                    'citations' => array_map(fn ($citation) => ['title' => $citation->title, 'url' => $citation->url], $answer->citations),
                    'orders' => array_map(fn ($order) => $order->reference, $answer->orders),
                    'handoff_suggested' => $answer->handoffSuggested ?: null,
                ]),
            ]);

            $conversation->forceFill(['last_message_at' => now()])->save();
        });
    }

    /**
     * Puts the conversation into the operator queue (again, if it was resolved).
     */
    public function requestHandoff(Conversation $conversation, ?string $email, ?string $note, string $reason): void
    {
        if ($conversation->hasOpenHandoff()) {
            $conversation->fill(array_filter([
                'contact_email' => $email,
                'handoff_note' => $this->maskNote($note),
            ]))->save();

            return;
        }

        $conversation->fill([
            'handoff_status' => HandoffStatus::Open,
            'handoff_reason' => $reason,
            'handoff_note' => $this->maskNote($note),
            'contact_email' => $email,
            'handoff_requested_at' => now(),
            'resolved_at' => null,
            'last_message_at' => now(),
        ])->save();

        rescue(fn () => event(new HandoffCreated($conversation)));
    }

    /**
     * An operator reply; the handoff is "in progress" from now on.
     */
    public function reply(Conversation $conversation, string $text, ?int $operatorId, string $operatorName): Message
    {
        return DB::transaction(function () use ($conversation, $text, $operatorId, $operatorName) {
            $message = $conversation->messages()->create([
                'role' => MessageRole::Operator,
                'content' => trim($text),
                'author_name' => $operatorName,
            ]);

            $conversation->forceFill([
                'handoff_status' => HandoffStatus::InProgress,
                'assignee_id' => $conversation->assignee_id ?? $operatorId,
                'assignee_name' => $conversation->assignee_name ?? $operatorName,
                'last_message_at' => now(),
            ])->save();

            return $message;
        });
    }

    public function assign(Conversation $conversation, ?int $operatorId, string $operatorName): void
    {
        $conversation->forceFill([
            'handoff_status' => HandoffStatus::InProgress,
            'assignee_id' => $operatorId,
            'assignee_name' => $operatorName,
        ])->save();
    }

    public function resolve(Conversation $conversation): void
    {
        $conversation->forceFill(['handoff_status' => HandoffStatus::Resolved, 'resolved_at' => now()])->save();
    }

    public function reopen(Conversation $conversation): void
    {
        $conversation->forceFill(['handoff_status' => HandoffStatus::Open, 'resolved_at' => null])->save();
    }

    /**
     * Operator replies for the widget, oldest first.
     *
     * @return list<array{id: int, text: string, author: string|null, at: string|null}>
     */
    public function operatorReplies(Conversation $conversation): array
    {
        return $conversation->messages()
            ->where('role', MessageRole::Operator->value)
            ->get()
            ->map(fn (Message $message) => [
                'id' => $message->id,
                'text' => $message->content,
                'author' => $message->author_name,
                'at' => $message->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    public function hasMessages(Conversation $conversation): bool
    {
        return $conversation->messages()->exists();
    }

    public function retentionDays(): int
    {
        return max(1, (int) ($this->config['retention_days'] ?? 30));
    }

    /**
     * "[1]", "[O2]" markers point to sources of an earlier request; without
     * them the model cannot mistake them for the current numbering.
     */
    public static function withoutMarkers(string $text): string
    {
        return trim((string) preg_replace('/\s*\[O?\d+\]/u', '', $text));
    }

    private function maskNote(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : $this->pii->mask($note)->text;
    }

    private function customerType(CustomerContext $customer): string
    {
        return match (true) {
            $customer->isUser() => 'user',
            $customer->isAnonymous() => 'anonymous',
            default => 'guest',
        };
    }
}
