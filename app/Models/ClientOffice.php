<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientOffice extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'medical_client_id',
        'name',
        'address',
        'city',
        'state',
        'postal_code',
        'phone',
        'email',
        'is_primary',
        'is_active',
        'schedule',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
            'schedule' => 'array',
        ];
    }

    public function medicalClient(): BelongsTo
    {
        return $this->belongsTo(MedicalClient::class);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(ClientStaff::class, 'office_id');
    }
}
