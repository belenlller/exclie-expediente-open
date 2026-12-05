<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BiosignalChannelTemplate extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'organization_id',
        'name',
        'signal_type',
        'is_shared',
        'channels',
        'filters',
    ];

    protected $casts = [
        'is_shared' => 'boolean',
        'channels' => 'array',
        'filters' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Plantillas que el usuario puede ver dentro de su organización:
     * las propias + todas las compartidas de la misma org.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query
            ->where('organization_id', $user->current_organization_id)
            ->where(function (Builder $q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('is_shared', true);
            });
    }

    public function scopeForSignalType(Builder $query, ?string $signalType): Builder
    {
        return $query->where('signal_type', $signalType ?: 'general');
    }
}
