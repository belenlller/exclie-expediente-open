<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @deprecated Use ConsultationDiagnosis (Gen 3 unified table) instead.
 * Kept for readonly access to legacy data. Do NOT write new records to this table.
 */
class ConsultationDiagnosisCie11 extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'consultation_diagnoses_cie11';

    protected $fillable = [
        'organization_id',
        'consultation_id',
        'cie11_code',
        'cie11_title',
        'is_primary',
        'notes',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }
}
