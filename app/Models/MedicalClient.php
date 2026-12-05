<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicalClient extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'organization_id',
        'display_name',
        'business_name',
        'rfc',
        'phone',
        'email_contact',
        'website',
        'logo_path',
        'plan',
        'status',
        'trial_ends_at',
        'subscription_starts_at',
        'subscription_ends_at',
        'monthly_rate',
        'settings',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'subscription_starts_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
            'monthly_rate' => 'decimal:2',
            'settings' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function offices(): HasMany
    {
        return $this->hasMany(ClientOffice::class);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(ClientStaff::class);
    }

    public function customTemplates(): HasMany
    {
        return $this->hasMany(CustomTemplate::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ClientPayment::class);
    }
}
