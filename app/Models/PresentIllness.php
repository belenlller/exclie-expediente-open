<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PresentIllness extends Model
{
    use HasFactory;

    protected $table = 'present_illnesses';

    protected $fillable = [
        'consultation_id',
        'complaint',
        'onset_date',
    ];

    protected $casts = [
        'onset_date' => 'date',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function extra(): HasOne
    {
        return $this->hasOne(PresentIllnessExtra::class, 'present_illness_id');
    }
}
