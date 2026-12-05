<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRateLimit extends Model
{
    protected $fillable = [
        'user_id',
        'max_requests_per_minute',
        'max_requests_per_hour',
        'max_tokens_per_day',
    ];

    protected function casts(): array
    {
        return [
            'max_requests_per_minute' => 'integer',
            'max_requests_per_hour' => 'integer',
            'max_tokens_per_day' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
