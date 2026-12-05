<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Procedencia "redactado con IA": qué modelo preparó el borrador y qué
 * médico lo confirmó. Append-only (Cumplimiento 2026 · Fase 4).
 */
class AiProvenance extends Model
{
    protected $table = 'ai_provenance';

    public const LEGEND = 'Borrador asistido por IA, revisado y confirmado por el médico.';

    protected $fillable = [
        'organization_id',
        'patient_id',
        'subject_type',
        'subject_id',
        'kind',
        'ai_model',
        'ai_provider',
        'source',
        'conversation_id',
        'confirmed_by_user_id',
        'confirmed_at',
        'ip',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
        ];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }
}
