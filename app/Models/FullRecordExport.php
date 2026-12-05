<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * «Mi copia» del médico: una copia completa y cifrada del expediente (tabla full_record_exports).
 *
 * Es bitácora y estado a la vez. Nunca se borra la fila; el paquete sí, al caducar o cuando quien lo pidió lo borra.
 * La contraseña del paquete no vive en el modelo ni en la base: solo cifrada en caché mientras se arma
 * (App\Domain\Privacy\Services\FullRecordExport\PackagePassword).
 */
class FullRecordExport extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_BUILDING = 'building';

    public const STATUS_READY = 'ready';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_DELETED = 'deleted';

    public const STATUS_FAILED = 'failed';

    public const PHASE_COUNTING = 'contando';

    public const PHASE_PATIENTS = 'pacientes';

    public const PHASE_SEALING = 'cifrando';

    /** Etiquetas para la pantalla y el Residente. */
    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'En espera',
        self::STATUS_BUILDING => 'Preparando',
        self::STATUS_READY => 'Lista para descargar',
        self::STATUS_EXPIRED => 'Caducó y se borró del servidor',
        self::STATUS_DELETED => 'La borraste del servidor',
        self::STATUS_FAILED => 'No se pudo generar',
    ];

    protected $fillable = [
        'uuid', 'user_id', 'organization_id', 'scope', 'status', 'phase', 'progress',
        'part', 'parts_total', 'part_first_patient_id', 'part_last_patient_id',
        'patients_total', 'patients_done', 'records_total', 'files_total', 'files_missing',
        'estimated_bytes', 'bytes_total', 'encryption', 'format_version', 'path',
        'ready_at', 'expires_at', 'downloads_count', 'first_downloaded_at', 'last_downloaded_at',
        'purged_at', 'purge_reason', 'failed_at', 'error',
        'consent_version', 'consented_at', 'requested_ip', 'user_agent',
    ];

    /** La ruta en disco no viaja al navegador por accidente. */
    protected $hidden = ['path'];

    protected $casts = [
        'progress' => 'integer',
        'part' => 'integer',
        'parts_total' => 'integer',
        'patients_total' => 'integer',
        'patients_done' => 'integer',
        'records_total' => 'integer',
        'files_total' => 'integer',
        'files_missing' => 'integer',
        'estimated_bytes' => 'integer',
        'bytes_total' => 'integer',
        'downloads_count' => 'integer',
        'ready_at' => 'datetime',
        'expires_at' => 'datetime',
        'first_downloaded_at' => 'datetime',
        'last_downloaded_at' => 'datetime',
        'purged_at' => 'datetime',
        'failed_at' => 'datetime',
        'consented_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $export) {
            $export->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_BUILDING], true);
    }

    public function isDownloadable(): bool
    {
        return $this->status === self::STATUS_READY
            && $this->purged_at === null
            && $this->path !== null
            && $this->expires_at?->isFuture() === true;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Carpeta de trabajo y entrega de esta copia (absoluta). Todo lo de la copia vive debajo; nada fuera. */
    public function workDir(): string
    {
        return rtrim((string) config('copia-completa.dir'), '/').'/'.$this->uuid;
    }

    /** Nombre del paquete: sin nombres de personas (el nombre del archivo no va cifrado). */
    public function downloadName(): string
    {
        $parte = (int) $this->parts_total > 1 ? '-parte-'.(int) $this->part.'-de-'.(int) $this->parts_total : '';

        return 'copia-exclie-'.$this->created_at->format('Y-m-d').$parte.'.zip';
    }

    /**
     * La parte anterior de una copia por partes, si la parte que se pide es su continuación: la última copia del
     * usuario que no falló (sin contar $exceptId) debe ser la parte $part - 1 de una serie de al menos $part partes, del
     * mismo establecimiento y alcance. La parte siguiente empieza después de su último paciente, así que entre partes
     * no se repite ni se salta a nadie aunque la lista de pacientes cambie entre una y otra.
     */
    public static function previousPartFor(int $userId, int $organizationId, string $scope, int $part, ?int $exceptId = null): ?self
    {
        if ($part < 2) {
            return null;
        }
        $last = self::query()
            ->where('user_id', $userId)
            ->where('status', '!=', self::STATUS_FAILED)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->latest('id')
            ->first();

        return $last !== null
            && in_array($last->status, [self::STATUS_READY, self::STATUS_EXPIRED, self::STATUS_DELETED], true)
            && (int) $last->organization_id === $organizationId
            && $last->scope === $scope
            && (int) $last->part === $part - 1
            && (int) $last->parts_total >= $part
            && $last->part_last_patient_id !== null
            ? $last
            : null;
    }

    /** Ruta absoluta del paquete, si existe. */
    public function packagePath(): ?string
    {
        return $this->path !== null ? $this->workDir().'/'.basename($this->path) : null;
    }
}
