<?php

namespace Krivbass3d\SupportCopilot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The customer's rating of one answer: thumbs up or down, and for a
 * thumbs down an optional comment (personal data masked).
 *
 * @property int $id
 * @property int $request_id
 * @property string $rating
 * @property string|null $comment
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Feedback extends Model
{
    public const UP = 'up';

    public const DOWN = 'down';

    protected $table = 'support_copilot_feedback';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<RequestLog, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(RequestLog::class, 'request_id');
    }
}
