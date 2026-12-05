<?php

namespace App\Mcp\Tools\Emr;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\MedicalCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search-cie11')]
#[Title('Buscar CIE-11')]
#[Description('Busca diagnósticos en el catálogo CIE-11 por código o descripción usando Scout/Meilisearch.')]
#[IsReadOnly]
class SearchCie11Tool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string('Término de búsqueda: código CIE-11 o descripción del diagnóstico'),
            'limit' => $schema->integer('Cantidad máxima de resultados (default: 20)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $query = $request->string('query');
        $limit = $request->integer('limit') ?: 20;

        try {
            if (empty($query)) {
                return Response::error('El parámetro "query" es obligatorio.');
            }

            // Use Scout search filtered by CIE-11 type
            $results = MedicalCatalog::search($query)
                ->query(fn ($q) => $q->where('type', 'CIE11'))
                ->take($limit)
                ->get()
                ->map(fn (MedicalCatalog $c) => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'description' => $c->description,
                    'type' => $c->type,
                ]);

            // If no results with Scout, try LIKE fallback for exact code searches
            if ($results->isEmpty()) {
                $results = MedicalCatalog::where('type', 'CIE11')
                    ->where(function ($q) use ($query) {
                        $q->where('code', 'LIKE', "%{$query}%")
                            ->orWhere('description', 'LIKE', "%{$query}%");
                    })
                    ->limit($limit)
                    ->get()
                    ->map(fn (MedicalCatalog $c) => [
                        'id' => $c->id,
                        'code' => $c->code,
                        'description' => $c->description,
                        'type' => $c->type,
                    ]);
            }

            $this->audit($request, 'emr', 'search-cie11', compact('query', 'limit'), true, null, $this->elapsed($startTime));

            return Response::json([
                'total' => $results->count(),
                'diagnoses' => $results->values()->all(),
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'search-cie11', compact('query', 'limit'), $e, $this->elapsed($startTime), "Error buscando CIE-11");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
