<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiJob extends Model
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';

    public const TYPE_NUTRITION_WEEKLY_PLAN = 'nutrition_weekly_plan';

    protected $fillable = [
        'user_id',
        'organization_id',
        'type',
        'status',
        'current_step',
        'progress_current',
        'progress_total',
        'payload',
        'result',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'result' => 'array',
        'progress_current' => 'integer',
        'progress_total' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function markRunning(?string $step = null): void
    {
        $this->update([
            'status' => self::STATUS_RUNNING,
            'current_step' => $step,
            'started_at' => $this->started_at ?: now(),
        ]);
    }

    public function setProgress(string $step, int $current, int $total): void
    {
        $this->update([
            'current_step' => $step,
            'progress_current' => $current,
            'progress_total' => $total,
        ]);
    }

    public function markDone(array $result = []): void
    {
        $this->update([
            'status' => self::STATUS_DONE,
            'result' => $result,
            'finished_at' => now(),
        ]);
    }

    public function markFailed(string $message): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'error_message' => $message,
            'finished_at' => now(),
        ]);
    }
}
