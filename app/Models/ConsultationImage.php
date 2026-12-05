<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationImage extends Model
{
    use HasFactory;

    protected $fillable = [
        'consultation_id',
        'path',
        'notes',
        'legacy_drive_filename',
        'legacy_id',
    ];

    /**
     * Get the consultation that owns this image.
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * Get the full URL for the image.
     *
     * Legacy v1 (path empieza con `legacy/`) se sirve vía LegacyAssetController
     * con auth + autorización por paciente, leyendo del disk `legacy_v1` (GCS).
     * Modernas usan el symlink `public/storage` directamente.
     */
    public function getUrlAttribute(): string
    {
        if (str_starts_with((string) $this->path, 'legacy/')) {
            // Preferir legacy_drive_filename: para ~17k filas el path está sin extensión
            // pero legacy_drive_filename la conserva (UUIDs tipo 6DCD00E6-...png o
            // DSC09785.jpg). El archivo en GCS se subió con extensión, así que el path
            // sin ext nunca matchea. Fallback a basename(path) para filas donde
            // legacy_drive_filename esté null.
            $filename = ! empty($this->legacy_drive_filename)
                ? basename((string) $this->legacy_drive_filename)
                : basename((string) $this->path);

            return route('clinical.consultations.legacy-image', [
                'consultation' => $this->consultation_id,
                'filename' => $filename,
            ]);
        }

        return asset('storage/'.$this->path);
    }

    /**
     * Get the thumbnail URL for the image.
     */
    public function getThumbnailUrlAttribute(): string
    {
        // For now, return the same URL. In the future, could generate actual thumbnails.
        return $this->url;
    }
}
