<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemoSession extends Model
{
    protected $fillable = [
        'role',
        'organization_id',
        'user_id',
        'patient_id',
        'expires_at',
        'cleaned_at',
        'ip',
        'user_agent',
        'lead_name',
        'lead_email',
        'lead_specialty',
        'lead_captured_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'cleaned_at' => 'datetime',
        'lead_captured_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** Minutos que le quedan al visitante (para el banner). */
    public function minutesLeft(): int
    {
        // Carbon 3 devuelve float en diffInMinutes: castear o el tipo revienta.
        return (int) max(0, (int) ceil((float) now()->diffInMinutes($this->expires_at, false)));
    }

    /** Vencidas y aún no limpiadas: lo que persigue el comando de limpieza. */
    public function scopeReapable(Builder $query): Builder
    {
        return $query->whereNull('cleaned_at')->where('expires_at', '<', now());
    }
}
