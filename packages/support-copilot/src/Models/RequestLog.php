<?php

namespace Krivbass3d\SupportCopilot\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One answered question: outcome, tokens and estimated cost. The question
 * is stored masked; no answer text, IP or user id.
 *
 * @property int $id
 * @property int|null $conversation_id
 * @property string $channel
 * @property string $locale
 * @property string $customer_type
 * @property string $status
 * @property string|null $reason
 * @property string $question
 * @property string|null $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $embedding_tokens
 * @property string $cost_eur
 * @property int $duration_ms
 * @property list<string> $tools
 * @property bool $handoff_suggested
 * @property Carbon|null $created_at
 */
class RequestLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'support_copilot_requests';

    protected $guarded = ['id'];

    protected $attributes = ['tools' => '[]'];

    protected function casts(): array
    {
        return [
            'tools' => 'array',
            'cost_eur' => 'decimal:6',
            'handoff_suggested' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * Requests since the start of today (app timezone).
     *
     * @param  Builder<self>  $query
     */
    public function scopeToday(Builder $query): void
    {
        $query->where('created_at', '>=', Carbon::today());
    }
}
