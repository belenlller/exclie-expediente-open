<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RadiologyReport extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'patient_id',
        'radiology_upload_id',
        'stored_file_id',
        'study_instance_uid',
        'generated_by',
        'ai_model',
        'ai_prompt_version',
        'status',
        'modality',
        'body_part',
        'technique_text',
        'clinical_info',
        'comparison_text',
        'findings_text',
        'impression_text',
        'ai_raw_response',
        'ai_confidence',
        'reviewed_by_user_id',
        'signed_by_user_id',
        'signed_at',
    ];

    protected $casts = [
        'ai_raw_response' => 'array',
        'ai_confidence' => 'array',
        'signed_at' => 'datetime',
    ];

    // --- Relationships ---

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }

    public function amendments(): HasMany
    {
        return $this->hasMany(RadiologyReportAmendment::class);
    }

    public function radiologyUpload(): BelongsTo
    {
        return $this->belongsTo(RadiologyUpload::class);
    }

    public function storedFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class);
    }

    // --- Scopes ---

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopeSigned($query)
    {
        return $query->where('status', 'signed');
    }

    public function scopeForPatient($query, int $patientId)
    {
        return $query->where('patient_id', $patientId);
    }

    // --- Helpers ---

    public function isSigned(): bool
    {
        return $this->status === 'signed';
    }

    public function canBeEdited(): bool
    {
        return in_array($this->status, ['draft', 'reviewed']);
    }
}
