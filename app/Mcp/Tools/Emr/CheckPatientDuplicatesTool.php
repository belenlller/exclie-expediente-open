<?php

namespace App\Mcp\Tools\Emr;

use App\Domain\Identity\Services\PatientDuplicateDetector;
use App\Mcp\Concerns\AuditsToolUsage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('check-patient-duplicates')]
#[Title('Verificar posible paciente duplicado')]
#[Description('Antes de dar de alta un paciente, busca en la organización expedientes con el mismo nombre + apellidos + fecha de nacimiento (sin importar acentos/mayúsculas) o la misma CURP. Ignora fechas basura del legacy (1969-12-31). Devuelve los que el médico puede abrir y cuántos más existen de otros médicos (sin datos). Si hay coincidencias, sugiere abrir el expediente existente en lugar de crear uno nuevo.')]
#[IsReadOnly]
class CheckPatientDuplicatesTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'first_name' => $schema->string('Nombre(s)'),
            'paternal_last_name' => $schema->string('Apellido paterno'),
            'maternal_last_name' => $schema->string('Apellido materno (opcional)'),
            'birth_date' => $schema->string('Fecha de nacimiento AAAA-MM-DD'),
            'curp' => $schema->string('CURP (opcional)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $start = microtime(true);
        $user = $request->user();
        if (! $user) {
            return Response::error('Usuario no autenticado.');
        }
        $data = [
            'first_name' => $request->string('first_name'), 'paternal_last_name' => $request->string('paternal_last_name'),
            'maternal_last_name' => $request->string('maternal_last_name'), 'birth_date' => $request->string('birth_date'),
            'curp' => $request->string('curp'),
        ];
        $data = array_map(fn ($v) => (string) $v === '' ? null : (string) $v, $data);
        $result = app(PatientDuplicateDetector::class)->findForNewPatient((int) $user->current_organization_id, $data, $user);
        $this->audit($request, 'emr', 'check-patient-duplicates', ['campos' => array_keys(array_filter($data))], true, null, (int) ((microtime(true) - $start) * 1000));

        return Response::json($result);
    }
}
