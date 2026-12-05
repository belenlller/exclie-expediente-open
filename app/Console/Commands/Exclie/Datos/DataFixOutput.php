<?php

namespace App\Console\Commands\Exclie\Datos;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Models\AuditLog;

/**
 * Salida común de los comandos de calidad de datos:
 *  - carpeta storage/app/data-fixes/<AAAA-MM-DD>/<HHMMSS>-<comando>[-ensayo]/ (0700)
 *  - respaldo.jsonl: una línea por valor cambiado {t, id, c, v} (tabla, id, columna, valor anterior).
 *    Solo ids y el valor viejo de la columna tocada: nunca nombres ni texto clínico.
 *  - reporte.json: conteos e ids.
 *  - una fila resumen en audit_logs al aplicar.
 */
final class DataFixOutput
{
    public readonly string $dir;

    /** @var resource|null */
    private $backup = null;

    public function __construct(string $command, bool $apply, ?string $dir = null)
    {
        $this->dir = $dir ?: storage_path('app/data-fixes/'.now()->format('Y-m-d').'/'.now()->format('His').'-'.$command.($apply ? '' : '-ensayo'));
        if (! is_dir($this->dir)) {
            mkdir($this->dir, 0700, true);
        }
    }

    /** Registra el valor anterior de una columna antes de cambiarla. */
    public function backup(string $table, int|string $id, string $column, mixed $old): void
    {
        $this->backup ??= fopen($this->dir.'/respaldo.jsonl', 'a');
        fwrite($this->backup, json_encode(['t' => $table, 'id' => $id, 'c' => $column, 'v' => $old], JSON_UNESCAPED_UNICODE)."\n");
    }

    /** Respaldo de filas completas (p. ej. filas de pivote que se reemplazan). */
    public function backupRow(string $table, array $row): void
    {
        $this->backup ??= fopen($this->dir.'/respaldo.jsonl', 'a');
        fwrite($this->backup, json_encode(['t' => $table, 'fila' => $row], JSON_UNESCAPED_UNICODE)."\n");
    }

    public function writeReport(array $report, string $name = 'reporte.json'): string
    {
        if ($this->backup) {
            fclose($this->backup);
            $this->backup = null;
        }
        $path = $this->dir.'/'.$name;
        file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $path;
    }

    /**
     * Renglón de audit_logs del comando, dentro de la transacción del arreglo (si el arreglo se revierte, su renglón
     * también). Solo se inserta: se sella después del commit, sin retener la cadena de nadie (CadenaDeHuellas).
     */
    public static function audit(string $action, ?string $entityType, ?int $entityId, array $context, ?int $orgId = null): void
    {
        CadenaDeHuellas::agregar(new AuditLog([
            'organization_id' => $orgId,
            'actor_user_id' => null,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'ip_address' => null,
            'user_agent' => 'artisan',
            'context' => $context,
        ]), $orgId);
    }
}
