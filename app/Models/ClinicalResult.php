<?php

namespace App\Models;

use App\Models\Concerns\HasDoctorPatientScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClinicalResult extends Model
{
    use HasDoctorPatientScope;
    use HasFactory;
    use SoftDeletes;

    protected $table = 'clinical_results';

    protected $fillable = [
        'organization_id',
        'patient_id',
        'consultation_id',
        'title',
        'result_text',
        'ai_summary_text',
        'ai_summary_model',
        'ai_summary_generated_at',
        'ai_summary_generated_by_user_id',
        'ai_summary_file_id',
        'ai_summary_result_text_hash',
        'numeric_value',
        'unit',
        'reference_range',
        'observed_at',
        'file_id',
        'link',
        'created_by_user_id',
        'legacy_id',
        'legacy_filename',
    ];

    protected $casts = [
        'numeric_value' => 'decimal:4',
        'observed_at' => 'datetime',
        'ai_summary_generated_at' => 'datetime',
    ];

    protected $appends = [
        'url',
        'is_legacy',
        'mime_type',
        'preview_kind',
    ];

    /**
     * URL para descargar/visualizar el archivo asociado al resultado.
     *  - Legacy v1 (legacy_filename): ruta proxied via LegacyAssetController.
     *  - Moderno (StoredFile): /storage/{file.path} (o el accessor del propio file).
     *  - Sólo enlace externo (link): lo devuelve el frontend tal cual via result.link.
     */
    public function getUrlAttribute(): ?string
    {
        if (! empty($this->legacy_filename) && $this->id) {
            return route('clinical.results.legacy-file', ['result' => $this->id]);
        }

        if ($this->relationLoaded('file') && $this->file && $this->file->path) {
            return asset('storage/'.$this->file->path);
        }

        return null;
    }

    public function getIsLegacyAttribute(): bool
    {
        return ! empty($this->legacy_filename);
    }

    /**
     * Mime type inferido del título (donde sí queda la extensión original)
     * o del filename moderno (StoredFile.mime_type).
     */
    public function getMimeTypeAttribute(): string
    {
        if ($this->relationLoaded('file') && $this->file?->mime_type) {
            return (string) $this->file->mime_type;
        }

        $ext = $this->extractExtension();

        return match ($ext) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'bmp' => 'image/bmp',
            'tif', 'tiff' => 'image/tiff',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'application/octet-stream',
        };
    }

    /**
     * Categoría de preview UI: image | pdf | other.
     * El frontend lo usa para decidir thumbnail vs ícono y lightbox vs window.open.
     */
    public function getPreviewKindAttribute(): string
    {
        $mime = $this->mime_type;

        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }

        if ($mime === 'application/pdf') {
            return 'pdf';
        }

        return 'other';
    }

    /**
     * Extrae la extensión del título (post "—") o del filename moderno.
     * Para legacy, los filenames en disco no tienen extensión, pero el title sí.
     */
    private function extractExtension(): string
    {
        $candidates = array_filter([
            $this->title,
            $this->relationLoaded('file') ? ($this->file?->original_name ?? null) : null,
            $this->legacy_filename,
        ]);

        foreach ($candidates as $name) {
            $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
            if ($ext !== '') {
                return $ext;
            }
        }

        return '';
    }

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

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
