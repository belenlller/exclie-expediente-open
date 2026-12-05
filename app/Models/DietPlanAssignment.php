<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @deprecated Superseded by NutritionTemplate system. 0 records in production.
 */
class DietPlanAssignment extends Model
{
    protected $fillable = [
        'organization_id',
        'patient_id',
        'consultation_id',
        'created_by_user_id',
        'template_id',
        'snapshot',
        'shopping_list',
        'consultation_file_id',
        'assigned_at',
    ];

    protected $casts = [
        'snapshot' => 'array',
        'shopping_list' => 'array',
        'assigned_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DietPlanTemplate::class, 'template_id');
    }

    public function consultationFile(): BelongsTo
    {
        return $this->belongsTo(ConsultationFile::class, 'consultation_file_id');
    }
}
