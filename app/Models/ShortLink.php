<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ShortLink extends Model
{
    protected $fillable = [
        'slug',
        'target_url',
        'expires_at',
        'click_count',
        'last_clicked_at',
        'created_by_user_id',
        'context_type',
        'context_id',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'last_clicked_at' => 'datetime',
        'click_count' => 'integer',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public static function generateUniqueSlug(int $length = 8): string
    {
        do {
            // Alphanumeric, mixed case → 62^8 ≈ 2.18e14 combinations.
            $slug = Str::random($length);
        } while (self::where('slug', $slug)->exists());

        return $slug;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function recordClick(): void
    {
        $this->increment('click_count');
        $this->update(['last_clicked_at' => now()]);
    }
}
