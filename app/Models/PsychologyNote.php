<?php

namespace App\Models;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PsychologyNote extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'patient_id',
        'user_id',
        'consultation_date',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'confidential_alert',
        'status',
        'finalized_at',
    ];

    protected $casts = [
        'consultation_date' => 'datetime',
        'finalized_at' => 'datetime',
        'confidential_alert' => 'boolean',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function psychologist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isFinalized(): bool
    {
        return $this->status === 'finalized';
    }
}
