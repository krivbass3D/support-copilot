<?php

namespace Krivbass3d\SupportCopilot\Privacy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Models\Feedback;
use Krivbass3d\SupportCopilot\Models\Message;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Throwable;

/**
 * GDPR access (Art. 15) and erasure (Art. 17) for one customer.
 *
 * A customer is found by the handoff contact e-mail (keyed hash) and by
 * the shop user accounts with that e-mail (conversations of logged-in
 * customers). Request log rows without a conversation (e.g. CLI) cannot
 * be linked to anyone and are not touched.
 */
final class CustomerData
{
    /**
     * Shop user ids with this e-mail, via privacy.user_model (default: the
     * auth "users" provider). Empty when there is no such model or table.
     *
     * @return list<int>
     */
    public function userIdsFor(string $email): array
    {
        $class = config('support-copilot.privacy.user_model') ?: config('auth.providers.users.model');

        if (! is_string($class) || ! is_subclass_of($class, Model::class)) {
            return [];
        }

        $column = (string) config('support-copilot.privacy.user_email_column', 'email');

        try {
            /** @var Model $model */
            $model = new $class;

            return $model->newQuery()
                ->whereRaw('lower('.$model->getConnection()->getQueryGrammar()->wrap($column).') = ?', [mb_strtolower(trim($email))])
                ->pluck($model->getKeyName())
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  list<int>  $userIds
     * @return Builder<Conversation>
     */
    public function conversations(string $email, array $userIds = []): Builder
    {
        return Conversation::query()
            ->where(fn (Builder $query) => $query
                ->where('contact_email_hash', Conversation::hashEmail($email))
                ->when($userIds !== [], fn (Builder $query) => $query->orWhereIn('user_id', $userIds)));
    }

    /**
     * @param  list<int>  $userIds
     * @return array{conversations: int, messages: int, handoffs: int, requests: int, feedback: int}
     */
    public function counts(string $email, array $userIds = []): array
    {
        $ids = $this->conversations($email, $userIds)->pluck('id');
        $requests = RequestLog::query()->whereIn('conversation_id', $ids);

        return [
            'conversations' => $ids->count(),
            'messages' => Message::query()->whereIn('conversation_id', $ids)->count(),
            'handoffs' => Conversation::query()->whereKey($ids)->whereNotNull('handoff_status')->count(),
            'requests' => (clone $requests)->count(),
            'feedback' => Feedback::query()->whereIn('request_id', (clone $requests)->select('id'))->count(),
        ];
    }

    /**
     * Everything stored about the customer, as plain arrays (for JSON).
     *
     * @param  list<int>  $userIds
     * @return array<string, mixed>
     */
    public function export(string $email, array $userIds = []): array
    {
        $conversations = $this->conversations($email, $userIds)->with('messages')->orderBy('id')->get();

        $requests = RequestLog::query()
            ->with('feedback')
            ->whereIn('conversation_id', $conversations->modelKeys())
            ->orderBy('id')
            ->get();

        return [
            'generated_at' => now()->toIso8601String(),
            'subject' => ['email' => $email, 'user_ids' => $userIds],
            'conversations' => $conversations->map(fn (Conversation $conversation) => [
                'id' => $conversation->id,
                'locale' => $conversation->locale,
                'customer_type' => $conversation->customer_type,
                'user_id' => $conversation->user_id,
                'order_reference' => $conversation->order_reference,
                'created_at' => $conversation->created_at->toIso8601String(),
                'last_message_at' => $conversation->last_message_at?->toIso8601String(),
                'handoff' => $conversation->handoff_status === null ? null : [
                    'status' => $conversation->handoff_status->value,
                    'reason' => $conversation->handoff_reason,
                    'note' => $conversation->handoff_note,
                    'contact_email' => $conversation->contact_email,
                    'requested_at' => $conversation->handoff_requested_at?->toIso8601String(),
                    'assignee_name' => $conversation->assignee_name,
                    'resolved_at' => $conversation->resolved_at?->toIso8601String(),
                ],
                'messages' => $conversation->messages->map(fn (Message $message) => [
                    'role' => $message->role->value,
                    'content' => $message->content,
                    'status' => $message->status,
                    'author_name' => $message->author_name,
                    'created_at' => $message->created_at?->toIso8601String(),
                ])->all(),
            ])->all(),
            'requests' => $requests->map(fn (RequestLog $log) => [
                'id' => $log->id,
                'conversation_id' => $log->conversation_id,
                'channel' => $log->channel,
                'locale' => $log->locale,
                'status' => $log->status,
                'question' => $log->question,
                'created_at' => $log->created_at?->toIso8601String(),
                'feedback' => $log->feedback === null ? null : [
                    'rating' => $log->feedback->rating,
                    'comment' => $log->feedback->comment,
                    'created_at' => $log->feedback->created_at?->toIso8601String(),
                ],
            ])->all(),
        ];
    }

    /**
     * Deletes the customer's data in one transaction. Request log rows are
     * deleted explicitly (their foreign key only nulls the conversation);
     * messages and feedback go with the cascade.
     *
     * @param  list<int>  $userIds
     * @return array{conversations: int, messages: int, handoffs: int, requests: int, feedback: int}
     */
    public function erase(string $email, array $userIds = []): array
    {
        return DB::transaction(function () use ($email, $userIds) {
            $counts = $this->counts($email, $userIds);
            $ids = $this->conversations($email, $userIds)->pluck('id');

            foreach ($ids->chunk(500) as $chunk) {
                RequestLog::query()->whereIn('conversation_id', $chunk)->delete();
                Conversation::query()->whereKey($chunk)->delete();
            }

            return $counts;
        });
    }
}
