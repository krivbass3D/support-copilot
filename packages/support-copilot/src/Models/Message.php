<?php

namespace Krivbass3d\SupportCopilot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Krivbass3d\SupportCopilot\Conversations\MessageRole;

/**
 * One message of a conversation: the customer's question (personal data
 * masked), the assistant's answer as shown, or an operator reply.
 *
 * @property int $id
 * @property int $conversation_id
 * @property MessageRole $role
 * @property string $content
 * @property string|null $status
 * @property string|null $author_name
 * @property array<string, mixed> $meta
 * @property Carbon|null $created_at
 */
class Message extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'support_copilot_messages';

    protected $guarded = ['id'];

    protected $attributes = ['meta' => '{}'];

    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
