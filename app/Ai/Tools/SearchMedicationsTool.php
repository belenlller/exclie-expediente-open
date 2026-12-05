<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Medication;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Búsqueda en el vademécum (Scout + fallback LIKE — regla 7).
 */
class SearchMedicationsTool implements Tool
{
    public function description(): string
    {
        return 'Busca medicamentos en el vademécum por nombre comercial o genérico. '
            .'Úsala antes de proponer una receta para usar nombres y presentaciones reales.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Nombre del medicamento, ej. "metformina"')->required(),
        ];
    }

    public function handle(Request $request): string
    {
        $q = trim((string) $request['query']);

        try {
            $rows = Medication::search($q)->take(8)->get();
        } catch (\Throwable) {
            $rows = collect();
        }

        if ($rows->isEmpty()) {
            $rows = Medication::where('name', 'like', "%{$q}%")
                ->orWhere('generic_name', 'like', "%{$q}%")
                ->limit(8)
                ->get();
        }

        return json_encode([
            'resultados' => $rows->map(fn ($m) => array_filter([
                'nombre' => $m->name,
                'generico' => $m->generic_name ?? null,
                'presentacion' => $m->presentation ?? null,
                'laboratorio' => $m->laboratory ?? null,
            ]))->values(),
        ], JSON_UNESCAPED_UNICODE);
    }
}
