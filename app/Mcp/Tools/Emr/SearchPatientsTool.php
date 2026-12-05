<?php

namespace App\Mcp\Tools\Emr;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Patient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search-patients')]
#[Title('Buscar Pacientes')]
#[Description('Busca pacientes por nombre, CURP o email usando Scout/Meilisearch. Solo retorna pacientes accesibles por el doctor autenticado.')]
#[IsReadOnly]
class SearchPatientsTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string('Término de búsqueda: nombre, CURP, email o ID público del paciente'),
            'limit' => $schema->integer('Cantidad máxima de resultados (default: 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $query = $request->string('query');
        $limit = $request->integer('limit') ?: 10;

        try {
            if (empty($query)) {
                return Response::error('El parámetro "query" es obligatorio.');
            }

            $userId = $request->user()?->id;

            if (! $userId) {
                return Response::error('Usuario no autenticado.');
            }

            $patients = Patient::visibleTo($request->user())
                ->searchTokens($query)
                ->limit($limit)
                ->get()
                ->map(fn (Patient $p) => [
                    'id' => $p->id,
                    'public_id' => $p->public_id,
                    'first_name' => $p->first_name,
                    'paternal_last_name' => $p->paternal_last_name,
                    'maternal_last_name' => $p->maternal_last_name,
                    'full_name' => $p->full_name,
                    'curp' => $p->curp,
                    'mobile_phone' => $p->mobile_phone,
                    'birth_date' => $p->birth_date?->format('Y-m-d'),
                    'sex' => $p->sex,
                    'age' => $p->age,
                ]);

            $this->audit($request, 'emr', 'search-patients', compact('query', 'limit'), true, null, $this->elapsed($startTime));

            return Response::json([
                'total' => $patients->count(),
                'patients' => $patients->values()->all(),
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'search-patients', compact('query', 'limit'), $e, $this->elapsed($startTime), "Error buscando pacientes");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
