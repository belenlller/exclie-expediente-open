<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DermatomeAssessmentMark extends Model
{
    protected $fillable = [
        'dermatome_assessment_id',
        'dermatome_id',
        'side',
        'color',
        'pain_level',
        'pain_type',
        'notes',
    ];

    protected $casts = [
        'pain_level' => 'integer',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(DermatomeAssessment::class, 'dermatome_assessment_id');
    }

    public function dermatome(): BelongsTo
    {
        return $this->belongsTo(Dermatome::class);
    }
}
