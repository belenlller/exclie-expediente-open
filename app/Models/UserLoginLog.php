<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserLoginLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'email_attempted',
        'status',
        'ip_address',
        'user_agent',
        'device_type',
        'session_duration_seconds',
        'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'session_duration_seconds' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeSuccessful(Builder $query): Builder
    {
        return $query->where('status', 'success');
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', 'failed');
    }

    public function scopeLogouts(Builder $query): Builder
    {
        return $query->where('status', 'logout');
    }

    public function scopeInLastDays(Builder $query, int $days): Builder
    {
        return $query->where('occurred_at', '>=', now()->subDays($days));
    }
}
