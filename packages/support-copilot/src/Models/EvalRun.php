<?php

namespace Krivbass3d\SupportCopilot\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One `copilot:eval` run.
 *
 * @property int $id
 * @property string $mode live or offline
 * @property string|null $model
 * @property int $cases
 * @property int $passed
 * @property bool $thresholds_passed
 * @property array<string, float|int|null> $metrics
 * @property array<string, array{value: float|int|null, limit: float|int, op: string, passed: bool|null}> $thresholds
 * @property list<array<string, mixed>> $results
 * @property string|null $git_ref
 * @property int $duration_ms
 * @property Carbon|null $created_at
 */
class EvalRun extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'support_copilot_eval_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'thresholds_passed' => 'boolean',
            'metrics' => 'array',
            'thresholds' => 'array',
            'results' => 'array',
        ];
    }

    /**
     * The run shown on the metrics page: the latest live run, else the latest offline one.
     */
    public static function latestForDisplay(): ?self
    {
        return self::query()->where('mode', 'live')->latest('id')->first()
            ?? self::query()->latest('id')->first();
    }
}
