<?php

namespace Krivbass3d\SupportCopilot\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Krivbass3d\SupportCopilot\Conversations\HandoffStatus;

/**
 * A chat conversation of the widget. The browser holds a random token, the
 * table only its hash. Handoff fields are set when the customer asks for a
 * human operator.
 *
 * @property int $id
 * @property string $token_hash
 * @property string $locale
 * @property string $customer_type
 * @property int|null $user_id
 * @property string|null $order_reference
 * @property HandoffStatus|null $handoff_status
 * @property string|null $handoff_reason
 * @property string|null $handoff_note
 * @property string|null $contact_email
 * @property Carbon|null $handoff_requested_at
 * @property int|null $assignee_id
 * @property string|null $assignee_name
 * @property Carbon|null $resolved_at
 * @property Carbon|null $last_message_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Conversation extends Model
{
    protected $table = 'support_copilot_conversations';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'contact_email'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'assignee_id' => 'integer',
            'handoff_status' => HandoffStatus::class,
            'contact_email' => 'encrypted',
            'handoff_requested_at' => 'datetime',
            'resolved_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeHandoffs(Builder $query): Builder
    {
        return $query->whereNotNull('handoff_status');
    }

    public function hasOpenHandoff(): bool
    {
        return $this->handoff_status === HandoffStatus::Open || $this->handoff_status === HandoffStatus::InProgress;
    }
}
