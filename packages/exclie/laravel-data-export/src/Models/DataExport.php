<?php

declare(strict_types=1);

namespace Exclie\DataExport\Models;

use Exclie\DataExport\Enums\ExportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Una exportación solicitada. Es la bitácora y, de paso, el estado del proceso.
 *
 * @property ExportStatus $status
 */
class DataExport extends Model
{
    protected $guarded = [];

    protected $casts = [
        'status' => ExportStatus::class,
        'consented_at' => 'datetime',
        'expires_at' => 'datetime',
        'downloaded_at' => 'datetime',
        'purged_at' => 'datetime',
    ];

    /** Nunca exponer el token de descarga en serializaciones accidentales. */
    protected $hidden = ['download_token'];

    protected static function booted(): void
    {
        static::creating(function (self $export) {
            $export->uuid ??= (string) Str::uuid();
            $export->download_token ??= Str::random(64);
        });
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function isDownloadable(): bool
    {
        return $this->status === ExportStatus::Ready
            && $this->expires_at?->isFuture()
            && $this->downloaded_at === null;
    }

    public function progressPercent(): int
    {
        if ($this->sections_total === 0) {
            return 0;
        }

        return (int) floor($this->sections_done / $this->sections_total * 100);
    }

    /** Nombre del archivo que ve el titular. */
    public function filename(string $ownerLabel): string
    {
        $slug = Str::slug($ownerLabel) ?: 'respaldo';

        return sprintf('respaldo-%s-%s.zip', $slug, $this->created_at->format('Y-m-d'));
    }
}
