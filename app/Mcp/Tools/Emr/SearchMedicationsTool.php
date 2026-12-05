<?php

namespace App\Mcp\Tools\Emr;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Medication;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search-medications')]
#[Title('Buscar Medicamentos')]
#[Description('Busca medicamentos en el vademécum por nombre comercial, genérico o laboratorio usando Scout/Meilisearch.')]
#[IsReadOnly]
class SearchMedicationsTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string('Término de búsqueda: nombre comercial, genérico o laboratorio'),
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

            $medications = Medication::search($query)
                ->query(fn ($q) => $q->visibleTo($request->user())->active())
                ->take($limit)
                ->get()
                ->map(fn (Medication $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'generic_name' => $m->generic_name,
                    'presentation' => $m->presentation,
                    'concentration' => $m->concentration,
                    'laboratory' => $m->laboratory,
                    'source' => $m->source,
                ]);

            $this->audit($request, 'emr', 'search-medications', compact('query', 'limit'), true, null, $this->elapsed($startTime));

            return Response::json([
                'total' => $medications->count(),
                'medications' => $medications->values()->all(),
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'search-medications', compact('query', 'limit'), $e, $this->elapsed($startTime), "Error buscando medicamentos");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
