<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ArchivoMedico extends Model
{
    protected $table = 'archivos_medicos';

    protected $fillable = [
        'paciente_id',
        'consulta_id',
        'tipo',
        'ruta_archivo',
        'nombre_original',
        'mime_type',
        'tamano_bytes',
    ];

    protected $casts = [
        'tamano_bytes' => 'integer',
    ];

    protected $appends = [
        'url_segura',
    ];

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'paciente_id');
    }

    public function consulta(): BelongsTo
    {
        return $this->belongsTo(Consultation::class, 'consulta_id');
    }

    /**
     * URL firmada (temporal) para descargar/visualizar el archivo desde GCS.
     * Nunca debe usarse Storage::url() para archivos médicos privados.
     */
    protected function urlSegura(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->ruta_archivo) {
                return null;
            }

            try {
                return Storage::disk('gcs')->temporaryUrl(
                    $this->ruta_archivo,
                    now()->addMinutes(30)
                );
            } catch (\Throwable $e) {
                // Fail closed: no URL if signing fails.
                return null;
            }
        });
    }
}
