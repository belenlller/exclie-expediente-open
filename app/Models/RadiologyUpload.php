<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Consultation;

class RadiologyUpload extends Model
{
    public const STATUS_INITIATED = 'initiated';
    public const STATUS_UPLOADING = 'uploading';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_PARTIAL_NO_PACS = 'partial_no_pacs';
    public const STATUS_PARTIAL_NO_GCS = 'partial_no_gcs';
    public const STATUS_FAILED = 'failed';
    public const STATUS_TEST_DATA_CLEANED = 'test_data_cleaned';

    protected $fillable = [
        'organization_id',
        'patient_id',
        'consultation_id',
        'uploaded_by_user_id',
        'upload_uuid',
        'status',
        'original_name',
        'mime_type',
        'size_bytes',
        'total_chunks',
        'uploaded_chunks',
        'file_disk',
        'file_path',
        'studies_json',
        'error_message',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'total_chunks' => 'integer',
            'uploaded_chunks' => 'integer',
            'studies_json' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function uploadedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * Enlaces de PACS externos (P0-4, 2026-11-02): la URL suele traer usuario y contraseña del PACS en base64
     * (parámetro `ac=`). Se guarda cifrada con la APP_KEY y solo el host en claro; nunca se manda al navegador.
     */
    public static function encryptPacsLink(string $url): array
    {
        return [
            'pacs_url_enc' => \Illuminate\Support\Facades\Crypt::encryptString($url),
            'pacs_host' => parse_url($url, PHP_URL_HOST) ?: 'PACS',
        ];
    }

    public static function studyHasPacsLink(array $study): bool
    {
        return ! empty($study['pacs_url_enc']) || ! empty($study['pacs_url']);
    }

    /** URL original del enlace (descifrada; tolera filas viejas en claro). */
    public static function pacsLinkFrom(array $study): ?string
    {
        if (! empty($study['pacs_url_enc'])) {
            return \Illuminate\Support\Facades\Crypt::decryptString($study['pacs_url_enc']);
        }

        return $study['pacs_url'] ?? null;
    }
}
