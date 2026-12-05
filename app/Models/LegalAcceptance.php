<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aceptación de una versión de documento legal por un usuario (y su expediente si es paciente). Append-only. */
class LegalAcceptance extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['legal_document_id', 'type', 'version', 'user_id', 'patient_id', 'channel', 'accepted_at', 'ip', 'user_agent'];

    protected $casts = ['accepted_at' => 'datetime'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }
}
