<?php

namespace App\Mcp\Tools\Dev;

use App\Mcp\Concerns\AuditsToolUsage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;
use ReflectionMethod;

#[Name('get-model-schema')]
#[Title('Get Model Schema')]
#[Description('Inspecciona un modelo Eloquent: columnas de la tabla, relaciones definidas y casts. Ejemplo: "Patient", "Consultation".')]
#[IsReadOnly]
class GetModelSchemaTool extends Tool
{
    use AuditsToolUsage;

    private const RELATION_TYPES = [
        BelongsTo::class,
        BelongsToMany::class,
        HasMany::class,
        HasManyThrough::class,
        HasOne::class,
        HasOneThrough::class,
        MorphMany::class,
        MorphOne::class,
        MorphTo::class,
        MorphToMany::class,
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'model' => $schema->string('Nombre del modelo (e.g. "Patient", "Consultation")'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $modelName = trim($request->string('model'));

        if (! $modelName) {
            $this->audit($request, 'dev', 'get-model-schema', compact('modelName'), false, 'Modelo vacío', $this->elapsed($startTime));

            return Response::error('Se requiere el nombre del modelo.');
        }

        try {
            $fqcn = "App\\Models\\{$modelName}";

            if (! class_exists($fqcn)) {
                $this->audit($request, 'dev', 'get-model-schema', compact('modelName'), false, "Clase {$fqcn} no encontrada", $this->elapsed($startTime));

                return Response::error("Modelo '{$modelName}' no encontrado en App\\Models\\.");
            }

            /** @var \Illuminate\Database\Eloquent\Model $instance */
            $instance = new $fqcn;
            $table = $instance->getTable();

            // Columns
            $columns = Schema::getColumns($table);
            $columnLines = [];
            foreach ($columns as $col) {
                $nullable = ($col['nullable'] ?? false) ? 'NULL' : 'NOT NULL';
                $default = isset($col['default']) ? " default({$col['default']})" : '';
                $columnLines[] = sprintf(
                    '  %-30s %-20s %s%s',
                    $col['name'] ?? '-',
                    $col['type_name'] ?? ($col['type'] ?? '-'),
                    $nullable,
                    $default
                );
            }

            // Casts
            $casts = $instance->getCasts();
            $castLines = [];
            foreach ($casts as $key => $value) {
                $castLines[] = "  {$key} => {$value}";
            }

            // Relationships via reflection
            $reflection = new ReflectionClass($fqcn);
            $relationLines = [];

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->class !== $fqcn) {
                    continue;
                }
                if ($method->getNumberOfParameters() > 0) {
                    continue;
                }

                $returnType = $method->getReturnType();

                if ($returnType === null) {
                    // Try to detect by calling the method and checking return type
                    continue;
                }

                $typeName = $returnType instanceof \ReflectionNamedType ? $returnType->getName() : (string) $returnType;

                foreach (self::RELATION_TYPES as $relationType) {
                    if ($typeName === $relationType || is_subclass_of($typeName, $relationType)) {
                        $shortType = class_basename($relationType);
                        $relationLines[] = "  {$method->getName()}() => {$shortType}";
                        break;
                    }
                }
            }

            // Traits
            $traits = array_map('class_basename', $reflection->getTraitNames());

            // Build output
            $output = "--- Modelo: {$modelName} ---\n";
            $output .= "Tabla: {$table}\n";
            $output .= 'Traits: ' . (empty($traits) ? 'ninguno' : implode(', ', $traits)) . "\n\n";

            $output .= "Columnas (" . count($columns) . "):\n";
            $output .= implode("\n", $columnLines) . "\n\n";

            $output .= 'Casts (' . count($casts) . "):\n";
            $output .= empty($castLines) ? "  (ninguno)\n" : implode("\n", $castLines) . "\n";
            $output .= "\n";

            $output .= 'Relaciones (' . count($relationLines) . "):\n";
            $output .= empty($relationLines) ? "  (ninguna detectada con return type)\n" : implode("\n", $relationLines) . "\n";

            $this->audit($request, 'dev', 'get-model-schema', compact('modelName'), true, null, $this->elapsed($startTime));

            return Response::text($output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-model-schema', compact('modelName'), $e, $this->elapsed($startTime), "Error inspeccionando modelo '{$modelName}'");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
