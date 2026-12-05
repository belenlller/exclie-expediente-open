<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Descargar mi expediente": ZIP generado en segundo plano (sin notas SOAP), disponible privacy.export.retention_hours. */
class PatientRecordExport extends Model
{
    protected $fillable = ['uuid', 'patient_id', 'user_id', 'status', 'disk', 'path', 'size_bytes', 'error', 'completed_at', 'expires_at', 'downloaded_at'];

    protected $casts = [
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
        'downloaded_at' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function isReady(): bool
    {
        return $this->status === 'ready' && $this->expires_at?->isFuture();
    }
}
