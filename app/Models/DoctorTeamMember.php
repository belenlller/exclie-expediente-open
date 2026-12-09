<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorTeamMember extends Model
{
    use HasFactory;

    /** Invitado, sin acceso todavía: espera a que el médico invitado acepte. */
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REMOVED = 'removed';

    /** El invitado rechazó la invitación. */
    public const STATUS_DECLINED = 'declined';

    protected $fillable = [
        'organization_id',
        'principal_user_id',
        'member_user_id',
        'status',
        'removed_at',
        'created_by_user_id',
        'removed_by_user_id',
    ];

    protected $casts = [
        'removed_at' => 'datetime',
    ];

    // ─── Relations ────────────────────────────────────────────────────────────

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function principal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'principal_user_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function removedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by_user_id');
    }

    // ─── Scopes ───────────────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active')->whereNull('removed_at');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING)->whereNull('removed_at');
    }

    public function scopeRemoved(Builder $query): Builder
    {
        return $query->where('status', 'removed');
    }

    public function scopeForPrincipal(Builder $query, int $userId): Builder
    {
        return $query->where('principal_user_id', $userId);
    }

    public function scopeForMember(Builder $query, int $userId): Builder
    {
        return $query->where('member_user_id', $userId);
    }
}
