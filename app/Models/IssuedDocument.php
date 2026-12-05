<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Documento clínico emitido y firmado (receta, orden, informe…). Inmutable: solo cambian cancelación, PDF y NOM-151.
 * Si hay un error se cancela con motivo y se emite otro (replaces_id), nunca se edita.
 */
class IssuedDocument extends Model
{
    public const STATUS_ISSUED = 'issued';

    public const STATUS_CANCELLED = 'cancelled';

    private const MUTABLE = [
        'status', 'cancelled_at', 'cancelled_by', 'cancellation_reason', 'cancellation_signature', 'replaced_by_id',
        'pdf_path', 'pdf_sha256', 'pdf_rendered_at', 'nom151_status', 'nom151_provider', 'nom151_receipt', 'nom151_at', 'updated_at',
    ];

    protected $fillable = [
        'uuid', 'verification_token', 'organization_id', 'issuer_user_id', 'patient_id', 'type', 'source_type', 'source_id',
        'series', 'folio', 'folio_display', 'schema_version', 'snapshot', 'canonical_string', 'content_sha256', 'signature',
        'signature_alg', 'certificate_id', 'certificate_serial', 'issued_at', 'status', 'cancelled_at', 'cancelled_by',
        'cancellation_reason', 'cancellation_signature', 'replaces_id', 'replaced_by_id', 'patient_visible', 'pdf_path',
        'pdf_sha256', 'pdf_rendered_at', 'nom151_status', 'nom151_provider', 'nom151_receipt', 'nom151_at',
    ];

    protected $hidden = ['canonical_string', 'nom151_receipt'];

    protected $casts = [
        'issued_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'pdf_rendered_at' => 'datetime',
        'nom151_at' => 'datetime',
        'patient_visible' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $doc) {
            $illegal = array_diff(array_keys($doc->getDirty()), self::MUTABLE);
            if ($illegal) {
                throw new LogicException('Documento emitido inmutable; campos: '.implode(', ', $illegal));
            }
        });
        static::deleting(fn () => throw new LogicException('Un documento emitido no se borra; se cancela.'));
    }

    public function snapshotData(): array
    {
        return json_decode($this->snapshot, true) ?? [];
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issuer_user_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(SigningCertificate::class, 'certificate_id');
    }

    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function verificationUrl(): string
    {
        return rtrim(config('signing.verify_url'), '/').'/'.$this->verification_token;
    }
}
