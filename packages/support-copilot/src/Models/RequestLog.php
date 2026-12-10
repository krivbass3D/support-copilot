<?php

namespace Krivbass3d\SupportCopilot\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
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

    /** Requests of `copilot:eval`: not counted in the daily budget or usage stats. */
    public const CHANNEL_EVAL = 'eval';

    /** Reply drafts for operators: cost counts, but not in the customer-facing quality stats. */
    public const CHANNEL_OPERATOR = 'operator';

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
     * @return HasOne<Feedback, $this>
     */
    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class, 'request_id');
    }

    /**
     * Real traffic only (widget, API, CLI), without eval runs.
     *
     * @param  Builder<self>  $query
     */
    public function scopeProduction(Builder $query): void
    {
        $query->where('channel', '!=', self::CHANNEL_EVAL);
    }

    /**
     * Questions of customers (no eval runs, no operator drafts).
     *
     * @param  Builder<self>  $query
     */
    public function scopeCustomerFacing(Builder $query): void
    {
        $query->whereNotIn('channel', [self::CHANNEL_EVAL, self::CHANNEL_OPERATOR]);
    }

    /**
     * Requests since the start of today in limits.budget_timezone. The start
     * is converted to the app timezone, in which created_at is stored.
     *
     * @param  Builder<self>  $query
     */
    public function scopeToday(Builder $query): void
    {
        $query->where('created_at', '>=', self::startOfToday());
    }

    /** Midnight in limits.budget_timezone, as a time in the app timezone. */
    public static function startOfToday(): Carbon
    {
        return Carbon::today(self::dayTimezone())->setTimezone((string) config('app.timezone', 'UTC'));
    }

    /** Timezone in which the daily budget and "today" start at midnight. */
    public static function dayTimezone(): string
    {
        $timezone = config('support-copilot.limits.budget_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : (string) config('app.timezone', 'UTC');
    }
}
