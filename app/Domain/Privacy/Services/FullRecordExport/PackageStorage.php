<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use App\Models\FullRecordExport;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Disco de las copias: carpeta, espacio libre y topes.
 *
 * El servidor comparte el disco interno entre la base de datos, los registros, la memoria virtual y otros sistemas; el
 * 28-nov tenía 11 GiB libres (98 % usado). Un paquete que lo llene tumba todo, así que se mide tres veces: al pedir la
 * copia (barato), al contar lo que va a pesar y justo antes de cifrar (con el tamaño exacto).
 */
final class PackageStorage
{
    private const GIB = 1073741824;

    public function baseDir(): string
    {
        return rtrim((string) config('copia-completa.dir'), '/');
    }

    public function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('No se pudo crear la carpeta de trabajo de la copia.');
        }
    }

    /** Bytes libres en el volumen de la carpeta (o de su ancestro existente más cercano). */
    public function freeBytes(?string $dir = null): ?int
    {
        $dir ??= $this->baseDir();
        while ($dir !== '' && $dir !== '/' && ! is_dir($dir)) {
            $dir = dirname($dir);
        }
        $free = @disk_free_space($dir !== '' ? $dir : '/');

        return $free === false ? null : (int) $free;
    }

    /** Lo que ocupan (o van a ocupar) las demás copias vivas en el servidor. */
    public function reservedBytes(?int $exceptId = null): int
    {
        $live = FullRecordExport::query()
            ->whereNull('purged_at')
            ->whereIn('status', [FullRecordExport::STATUS_PENDING, FullRecordExport::STATUS_BUILDING, FullRecordExport::STATUS_READY])
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->get(['status', 'bytes_total', 'estimated_bytes']);

        return (int) $live->sum(fn (FullRecordExport $e) => $e->status === FullRecordExport::STATUS_READY
            ? $e->bytes_total
            : $e->estimated_bytes);
    }

    /**
     * ¿Cabe una copia de este tamaño? null = sí; si no, el motivo para la pantalla.
     */
    public function refusal(int $bytes, ?int $exceptId = null): ?string
    {
        $maxPackage = (int) round((float) config('copia-completa.max_package_gb') * self::GIB);
        if ($bytes > $maxPackage) {
            return sprintf(
                'Tu copia pesaría unos %s y el tope por copia es de %s. Escríbenos a soporte para entregártela por partes.',
                self::human($bytes), self::human($maxPackage),
            );
        }

        $maxTotal = (int) round((float) config('copia-completa.max_total_gb') * self::GIB);
        if ($this->reservedBytes($exceptId) + $bytes > $maxTotal) {
            return 'En este momento hay otras copias ocupando el espacio reservado para ellas. Inténtalo en unas horas.';
        }

        $free = $this->freeBytes();
        $minFree = (int) round((float) config('copia-completa.min_free_gb') * self::GIB);
        if ($free !== null && $free - $bytes < $minFree) {
            return 'El servidor no tiene espacio libre suficiente para preparar tu copia ahora. Ya quedó el aviso; inténtalo más tarde.';
        }

        return null;
    }

    /**
     * Mientras se escriben los expedientes: ¿queda la reserva libre del servidor? null = sí; si no, el motivo. Se revisa
     * antes de cada bloque de pacientes, porque el estimado puede quedarse corto y otros procesos también escriben.
     */
    public function writingRefusal(): ?string
    {
        $free = $this->freeBytes();
        $minFree = (int) round((float) config('copia-completa.min_free_gb') * self::GIB);

        return $free !== null && $free < $minFree
            ? 'El servidor se quedó sin espacio libre suficiente mientras se preparaba tu copia. Borramos lo que se había escrito; inténtalo más tarde.'
            : null;
    }

    /** Borra la carpeta de una copia. Solo dentro de la carpeta base y solo una carpeta con nombre de UUID. */
    public function deleteWorkDir(FullRecordExport $export): void
    {
        $this->deleteDir($export->workDir());
    }

    public function deleteDir(string $dir): void
    {
        $base = $this->baseDir();
        $name = basename($dir);
        if (dirname($dir) !== $base || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $name)) {
            throw new RuntimeException('Ruta de copia fuera de la carpeta de copias.');
        }
        if (is_dir($dir)) {
            File::deleteDirectory($dir);
        }
    }

    /** @return list<string> carpetas de copias que hay en disco (nombre = uuid). */
    public function workDirs(): array
    {
        $base = $this->baseDir();
        if (! is_dir($base)) {
            return [];
        }

        return array_values(array_filter(
            glob($base.'/*', GLOB_ONLYDIR) ?: [],
            fn (string $d) => (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', basename($d)),
        ));
    }

    public static function human(int $bytes): string
    {
        if ($bytes >= self::GIB) {
            return number_format($bytes / self::GIB, 1).' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        return max(1, (int) ceil($bytes / 1024)).' KB';
    }
}
