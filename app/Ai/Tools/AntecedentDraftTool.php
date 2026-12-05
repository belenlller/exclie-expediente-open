<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * BORRADOR de antecedentes clínicos del paciente. NO escribe: el médico
 * confirma en pantalla (POST /v2/residente/antecedent/confirm).
 */
class AntecedentDraftTool implements Tool
{
    private const TYPES = ['PATOLOGICO', 'NO_PATOLOGICO', 'QUIRURGICO', 'GINECOLOGICO', 'HEREDOFAMILIAR'];

    public function __construct(
        private readonly User $doctor,
        private readonly Patient $patient,
    ) {}

    public function description(): string
    {
        return 'Prepara antecedentes clínicos (patológicos, quirúrgicos, heredofamiliares, etc.) '
            .'para agregarlos al expediente del paciente, con confirmación del médico. Úsala '
            .'cuando el médico mencione antecedentes nuevos a registrar. Después de llamarla, '
            .'copia el bloque ```antecedent-draft ...``` que devuelve EXACTAMENTE como viene.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'antecedents' => $schema->array()->items($schema->object(fn ($s) => [
                'antecedent_type' => $s->string()->enum(self::TYPES)->required(),
                'description' => $s->string()->description('Ej. "Diabetes mellitus tipo 2 (madre)"')->required(),
                'is_denied' => $s->boolean()->description('true si el paciente NIEGA el antecedente'),
                'since_text' => $s->string()->description('Desde cuándo, ej. "hace 5 años"'),
            ]))->required(),
        ];
    }

    public function handle(Request $request): string
    {
        $items = collect($request['antecedents'] ?? [])
            ->filter(fn ($a) => ! empty($a['description']) && in_array($a['antecedent_type'] ?? '', self::TYPES, true))
            ->map(fn ($a) => [
                'antecedent_type' => $a['antecedent_type'],
                'description' => (string) $a['description'],
                'is_denied' => (bool) ($a['is_denied'] ?? false),
                'since_text' => $a['since_text'] ?? null,
            ])->values();

        if ($items->isEmpty()) {
            return json_encode(['error' => 'Necesito al menos un antecedente con tipo y descripción.'], JSON_UNESCAPED_UNICODE);
        }

        $draft = [
            'type' => 'antecedent_draft',
            'patient_id' => $this->patient->id,
            'patient_name' => trim("{$this->patient->first_name} {$this->patient->paternal_last_name}"),
            'antecedents' => $items,
        ];

        return "Borrador de antecedentes listo. Incluye este bloque tal cual en tu respuesta:\n```antecedent-draft\n"
            .json_encode($draft, JSON_UNESCAPED_UNICODE)
            ."\n```";
    }
}
