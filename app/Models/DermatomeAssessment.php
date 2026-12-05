<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DermatomeAssessment extends Model
{
    use SoftDeletes;

    // `pencil_layers` queda en la tabla pero fuera del código: era de la etapa
    // de dibujo libre, que desapareció. No se borra la columna porque es una
    // tabla clínica viva y la importación legacy puede querer registrar
    // procedencia ahí.
    protected $fillable = [
        'patient_id',
        'consultation_id',
        'doctor_id',
        'organization_id',
        'figure',
        'event_label',
        'snapshot_url',
        'snapshot_width',
        'snapshot_height',
        'immutable',
        'signed_at',
        'signed_by',
        'notes',
        'source_type',
        'legacy_filename',
        'legacy_consultation_id',
        'consultation_image_id',
        'ai_summary',
    ];

    protected $casts = [
        'immutable' => 'boolean',
        'signed_at' => 'datetime',
        'ai_summary' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $model) {
            if ($model->getOriginal('immutable') !== true) {
                return;
            }

            // Excepción acotada: el "Resumen IA" es contenido DERIVADO (una
            // relectura automática de lo que el médico ya firmó), no el registro
            // clínico en sí. Cachearlo no altera hallazgos, marcas ni firma, así
            // que se permite sobre una evaluación inmutable — igual que
            // `ai_evaluation` en los estudios de bioseñales. Cualquier otro
            // campo sigue bloqueado por NOM-004.
            $cambios = array_keys($model->getDirty());
            if (empty(array_diff($cambios, ['ai_summary', 'updated_at']))) {
                return;
            }

            throw new DomainException(
                'DermatomeAssessment is immutable post-firma (NOM-004). Use a new assessment to record evolution.'
            );
        });

        static::deleting(function (self $model) {
            if ($model->isForceDeleting() && $model->getOriginal('immutable') === true) {
                throw new DomainException(
                    'Cannot force-delete a signed DermatomeAssessment (NOM-004).'
                );
            }
        });
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(DermatomeAssessmentMark::class);
    }

    public function consultationImage(): BelongsTo
    {
        return $this->belongsTo(ConsultationImage::class);
    }
}
