<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientStaff extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'client_staff';

    protected $fillable = [
        'medical_client_id',
        'user_id',
        'office_id',
        'staff_role',
        'position_title',
        'is_active',
        'hired_at',
        'terminated_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'hired_at' => 'date',
            'terminated_at' => 'date',
        ];
    }

    public function medicalClient(): BelongsTo
    {
        return $this->belongsTo(MedicalClient::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(ClientOffice::class, 'office_id');
    }
}
