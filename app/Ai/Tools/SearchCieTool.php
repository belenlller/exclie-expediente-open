<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\MedicalCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Búsqueda de diagnósticos CIE-10 / CIE-11 en medical_catalogs.
 * Scout (Meilisearch) con fallback a LIKE — regla 7 del proyecto.
 */
class SearchCieTool implements Tool
{
    public function description(): string
    {
        return 'Busca códigos de diagnóstico CIE-10 o CIE-11 por descripción o código. '
            .'Úsala SIEMPRE antes de proponer un diagnóstico, para usar el código oficial.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Texto o código a buscar, ej. "diabetes tipo 2"')->required(),
            'system' => $schema->string()->enum(['CIE10', 'CIE11'])->description('Catálogo (default CIE11)'),
        ];
    }

    public function handle(Request $request): string
    {
        $type = in_array($request['system'], ['CIE10', 'CIE11'], true) ? $request['system'] : 'CIE11';
        $q = trim((string) $request['query']);

        try {
            $rows = MedicalCatalog::search($q)
                ->query(fn ($qb) => $qb->where('type', $type))
                ->take(8)
                ->get();
        } catch (\Throwable) {
            $rows = collect();
        }

        if ($rows->isEmpty()) {
            $rows = MedicalCatalog::where('type', $type)
                ->where(fn ($qb) => $qb->where('description', 'like', "%{$q}%")->orWhere('code', 'like', "{$q}%"))
                ->limit(8)
                ->get();
        }

        return json_encode([
            'sistema' => $type,
            'resultados' => $rows->map(fn ($r) => ['code' => $r->code, 'description' => $r->description])->values(),
        ], JSON_UNESCAPED_UNICODE);
    }
}
