<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class QuestionnaireApplication extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'consultation_id',
        'questionnaire_instrument_id',
        'patient_id',
        'organization_id',
        'created_by_user_id',
        'informant_name',
        'informant_relationship',
        'subject_age_years',
        'start_items',
        'responses',
        'raw_scores',
        'recommendations',
        'notes',
        'finalized_at',
    ];

    protected $casts = [
        'subject_age_years' => 'decimal:1',
        'start_items' => 'array',
        'responses' => 'array',
        'raw_scores' => 'array',
        'recommendations' => 'array',
        'finalized_at' => 'datetime',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireInstrument::class, 'questionnaire_instrument_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
