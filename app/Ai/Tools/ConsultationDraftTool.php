<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Prepara un BORRADOR de consulta (SOAP + diagnósticos + recetas + órdenes).
 * NO escribe en el expediente: el médico lo confirma en pantalla y la consulta
 * nace SIN FIRMAR (is_approved=false) para revisión y firma en la UI completa.
 */
class ConsultationDraftTool implements Tool
{
    public function __construct(
        private readonly User $doctor,
        private readonly Patient $patient,
    ) {}

    public function description(): string
    {
        return 'Prepara el borrador de una consulta médica completa (motivo, SOAP, '
            .'diagnósticos CIE con código oficial, recetas y órdenes de estudio) para que '
            .'el médico lo revise y firme. Úsala cuando pidan "prepara la consulta", '
            .'"redacta la nota" o similar. Busca los códigos CIE ANTES con la tool de '
            .'búsqueda. Después de llamarla, copia el bloque ```consultation-draft ...``` '
            .'que devuelve EXACTAMENTE como viene en tu respuesta.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'reason' => $schema->string()->description('Motivo de consulta')->required(),
            'subjective' => $schema->string()->description('Subjetivo: padecimiento actual'),
            'objective' => $schema->string()->description('Objetivo: exploración/hallazgos'),
            'assessment' => $schema->string()->description('Análisis'),
            'plan' => $schema->string()->description('Plan'),
            'diagnoses' => $schema->array()->items($schema->object(fn ($s) => [
                'code_system' => $s->string()->enum(['icd10', 'icd11'])->required(),
                'code' => $s->string()->required(),
                'description' => $s->string()->required(),
                'is_primary' => $s->boolean(),
            ])),
            'prescriptions' => $schema->array()->items($schema->object(fn ($s) => [
                'medication' => $s->string()->required(),
                'dosage' => $s->string()->required(),
                'frequency' => $s->string()->required(),
                'duration' => $s->string()->required(),
                'route' => $s->string()->description('Vía, ej. oral'),
                'notes' => $s->string(),
            ])),
            'study_orders' => $schema->array()->items($schema->object(fn ($s) => [
                'study_name' => $s->string()->required(),
                'instructions' => $s->string(),
                'type' => $s->string()->enum(['Laboratorio', 'Gabinete'])->description('Laboratorio o Gabinete (imagen, ECG, endoscopía)'),
            ])),
            'vaccines' => $schema->array()->items($schema->object(fn ($s) => [
                'vaccine_name' => $s->string()->required(),
                'dose_type' => $s->string()->description('Ej. refuerzo, primera dosis'),
                'application_date' => $s->string()->description('Y-m-d (default hoy)'),
                'lot_number' => $s->string()->description('Lote (COFEPRIS)'),
                'manufacturer' => $s->string()->description('Fabricante (COFEPRIS)'),
                'expiry_date' => $s->string()->description('Caducidad Y-m-d (COFEPRIS)'),
            ])),
        ];
    }

    public function handle(Request $request): string
    {
        if (empty(trim((string) $request['reason']))) {
            return json_encode(['error' => 'El borrador necesita al menos el motivo de consulta.'], JSON_UNESCAPED_UNICODE);
        }

        $draft = [
            'type' => 'consultation_draft',
            'patient_id' => $this->patient->id,
            'patient_name' => trim("{$this->patient->first_name} {$this->patient->paternal_last_name}"),
            'reason' => (string) $request['reason'],
            'subjective' => $request['subjective'] ?: null,
            'objective' => $request['objective'] ?: null,
            'assessment' => $request['assessment'] ?: null,
            'plan' => $request['plan'] ?: null,
            'diagnoses' => collect($request['diagnoses'] ?? [])->filter(fn ($d) => ! empty($d['code']))->values(),
            'prescriptions' => collect($request['prescriptions'] ?? [])->filter(fn ($p) => ! empty($p['medication']))->values(),
            'study_orders' => collect($request['study_orders'] ?? [])->filter(fn ($o) => ! empty($o['study_name']))->values(),
            'vaccines' => collect($request['vaccines'] ?? [])->filter(fn ($v) => ! empty($v['vaccine_name']))->values(),
        ];

        // Aviso de alergias (no bloquea): el médico decide.
        $allergyWarning = app(\App\Domain\Clinical\Services\PatientAllergyStatusService::class)->warningForPrescriptions($this->patient, $draft['prescriptions'] ?? []);

        return $allergyWarning."Borrador de consulta listo. Incluye este bloque tal cual en tu respuesta:\n```consultation-draft\n"
            .json_encode($draft, JSON_UNESCAPED_UNICODE)
            ."\n```";
    }
}
