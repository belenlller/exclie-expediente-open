<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameScore extends Model
{
    protected $fillable = [
        'user_id', 'game', 'score', 'level', 'time_seconds', 'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'score' => 'integer',
        'level' => 'integer',
        'time_seconds' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForGame($query, string $game)
    {
        return $query->where('game', $game);
    }

    public function scopeTopScores($query, string $game, int $limit = 10)
    {
        return $query->forGame($game)
            ->orderByDesc('score')
            ->limit($limit);
    }

    public function scopePersonalBest($query, int $userId, string $game)
    {
        return $query->where('user_id', $userId)
            ->forGame($game)
            ->orderByDesc('score')
            ->limit(1);
    }
}
