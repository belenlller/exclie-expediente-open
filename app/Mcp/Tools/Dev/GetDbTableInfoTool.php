<?php

namespace App\Mcp\Tools\Dev;

use App\Mcp\Concerns\AuditsToolUsage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-db-table-info')]
#[Title('Get DB Table Info')]
#[Description('Muestra información completa de una tabla de la base de datos: columnas (tipo, nullable, default) e índices.')]
#[IsReadOnly]
class GetDbTableInfoTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'table' => $schema->string('Nombre de la tabla (e.g. "patients", "consultations")'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $table = trim($request->string('table'));

        if (! $table) {
            $this->audit($request, 'dev', 'get-db-table-info', compact('table'), false, 'Tabla vacía', $this->elapsed($startTime));

            return Response::error('Se requiere el nombre de la tabla.');
        }

        try {
            if (! Schema::hasTable($table)) {
                // List available tables as suggestion
                $tables = Schema::getTableListing();
                $suggestions = array_filter($tables, fn (string $t) => str_contains($t, $table));
                $suggestText = ! empty($suggestions) ? "\n\nTablas similares: " . implode(', ', array_slice($suggestions, 0, 10)) : '';

                $this->audit($request, 'dev', 'get-db-table-info', compact('table'), false, "Tabla no encontrada: {$table}", $this->elapsed($startTime));

                return Response::error("Tabla '{$table}' no encontrada.{$suggestText}");
            }

            // Columns
            $columns = Schema::getColumns($table);
            $output = "--- Tabla: {$table} ---\n\n";

            // Row count
            try {
                $rowCount = DB::table($table)->count();
                $output .= "Registros: {$rowCount}\n\n";
            } catch (\Throwable) {
                $output .= "Registros: (no se pudo contar)\n\n";
            }

            $output .= "Columnas (" . count($columns) . "):\n";
            $output .= sprintf("  %-30s %-20s %-10s %-10s %s\n", 'NOMBRE', 'TIPO', 'NULLABLE', 'AUTO_INC', 'DEFAULT');
            $output .= '  ' . str_repeat('-', 90) . "\n";

            foreach ($columns as $col) {
                $nullable = ($col['nullable'] ?? false) ? 'SI' : 'NO';
                $autoInc = ($col['auto_increment'] ?? false) ? 'SI' : '-';
                $default = $col['default'] ?? '-';
                $type = $col['type_name'] ?? ($col['type'] ?? '-');

                $output .= sprintf(
                    "  %-30s %-20s %-10s %-10s %s\n",
                    $col['name'] ?? '-',
                    $type,
                    $nullable,
                    $autoInc,
                    $default
                );
            }

            // Indexes
            $indexes = Schema::getIndexes($table);

            $output .= "\nÍndices (" . count($indexes) . "):\n";

            if (empty($indexes)) {
                $output .= "  (sin índices)\n";
            } else {
                $output .= sprintf("  %-35s %-10s %-10s %s\n", 'NOMBRE', 'TIPO', 'UNIQUE', 'COLUMNAS');
                $output .= '  ' . str_repeat('-', 85) . "\n";

                foreach ($indexes as $index) {
                    $name = $index['name'] ?? '-';
                    $type = $index['type'] ?? '-';
                    $unique = ($index['unique'] ?? false) ? 'SI' : 'NO';
                    $indexColumns = is_array($index['columns'] ?? null) ? implode(', ', $index['columns']) : '-';

                    $output .= sprintf(
                        "  %-35s %-10s %-10s %s\n",
                        $name,
                        $type,
                        $unique,
                        $indexColumns
                    );
                }
            }

            // Foreign keys
            try {
                $foreignKeys = Schema::getForeignKeys($table);
                if (! empty($foreignKeys)) {
                    $output .= "\nForeign Keys (" . count($foreignKeys) . "):\n";
                    foreach ($foreignKeys as $fk) {
                        $fkColumns = is_array($fk['columns'] ?? null) ? implode(', ', $fk['columns']) : '-';
                        $foreignTable = $fk['foreign_table'] ?? '-';
                        $foreignColumns = is_array($fk['foreign_columns'] ?? null) ? implode(', ', $fk['foreign_columns']) : '-';
                        $onUpdate = $fk['on_update'] ?? '-';
                        $onDelete = $fk['on_delete'] ?? '-';

                        $output .= "  {$fkColumns} -> {$foreignTable}({$foreignColumns}) ON UPDATE {$onUpdate} ON DELETE {$onDelete}\n";
                    }
                }
            } catch (\Throwable) {
                // getForeignKeys might not be available in all Laravel versions
            }

            $this->audit($request, 'dev', 'get-db-table-info', compact('table'), true, null, $this->elapsed($startTime));

            return Response::text($output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-db-table-info', compact('table'), $e, $this->elapsed($startTime), "Error inspeccionando tabla '{$table}'");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
