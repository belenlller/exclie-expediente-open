<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Consultation;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Prepara un BORRADOR de receta(s) ligado a una consulta EXISTENTE del
 * paciente (trazabilidad NOM-004: toda receta cuelga de una consulta).
 * Solo consultas dentro de la ventana de edición; para consultas cerradas
 * el agente ofrece addendum o consulta nueva. NO escribe: el médico confirma.
 */
class PrescriptionDraftTool implements Tool
{
    public function __construct(
        private readonly User $doctor,
        private readonly Patient $patient,
    ) {}

    public function description(): string
    {
        return 'Prepara el borrador de una o más recetas ligadas a una consulta EXISTENTE '
            .'del paciente (pide antes al médico a qué consulta ligarlas; los IDs vienen '
            .'en la tool de contexto). Si el médico quiere una consulta nueva, usa la tool '
            .'de borrador de consulta en su lugar. Verifica nombres reales de medicamentos '
            .'con la tool de vademécum. Después de llamarla, copia el bloque '
            .'```prescription-draft ...``` que devuelve EXACTAMENTE como viene.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'consultation_id' => $schema->integer()
                ->description('ID de la consulta existente a la que se ligan las recetas')
                ->required(),
            'prescriptions' => $schema->array()->items($schema->object(fn ($s) => [
                'medication' => $s->string()->required(),
                'dosage' => $s->string()->required(),
                'frequency' => $s->string()->required(),
                'duration' => $s->string()->required(),
                'route' => $s->string()->description('Vía, ej. oral'),
                'notes' => $s->string(),
            ]))->required(),
        ];
    }

    public function handle(Request $request): string
    {
        // Solo una consulta que el médico ve en pantalla: la tarjeta del borrador muestra su fecha y su motivo (B2,
        // 2026-11-29). Una oculta responde igual que una que no existe.
        $ownerId = app(\App\Domain\Clinical\Services\ClinicalAiAccess::class)->consultationOwnerFilter($this->patient, $this->doctor);
        $consultation = $this->patient->consultations()
            ->whereKey((int) $request['consultation_id'])
            ->when($ownerId !== null, fn ($q) => $q->where('created_by_user_id', $ownerId))
            ->first();

        if ($consultation === null) {
            return json_encode(['error' => 'Esa consulta no existe en el expediente de este paciente.'], JSON_UNESCAPED_UNICODE);
        }

        if ($consultation->requiresEditReason()) {
            return json_encode([
                'error' => 'La consulta del '.$consultation->consulted_at?->format('Y-m-d')
                    .' tiene más de '.Consultation::EDIT_REASON_AFTER_HOURS.' horas: los cambios llevan motivo. '
                    .'Ofrece al médico: agregar la receta con el botón Editar de la consulta (pide el motivo y '
                    .'guarda la versión anterior) o registrarla en una consulta nueva.',
            ], JSON_UNESCAPED_UNICODE);
        }

        $items = collect($request['prescriptions'] ?? [])
            ->filter(fn ($p) => ! empty($p['medication']))
            ->values();

        if ($items->isEmpty()) {
            return json_encode(['error' => 'El borrador necesita al menos un medicamento.'], JSON_UNESCAPED_UNICODE);
        }

        $draft = [
            'type' => 'prescription_draft',
            'patient_id' => $this->patient->id,
            'patient_name' => trim("{$this->patient->first_name} {$this->patient->paternal_last_name}"),
            'consultation_id' => $consultation->id,
            'consultation_label' => trim(($consultation->consulted_at?->format('Y-m-d') ?? '').' · '.mb_substr((string) $consultation->reason, 0, 60)),
            'prescriptions' => $items,
        ];

        // Aviso de alergias (no bloquea): el médico decide.
        $allergyWarning = app(\App\Domain\Clinical\Services\PatientAllergyStatusService::class)->warningForPrescriptions($this->patient, $draft['prescriptions'] ?? []);

        // Tramadol y demás sustancias del DOF 15-ene-2026: aviso (no bloquea), el grupo lo elige el médico.
        $controlWarning = \App\Domain\Clinical\Services\ControlledSubstances::draftWarning($draft['prescriptions'] ?? []);

        return $allergyWarning.$controlWarning."Borrador de receta listo. Incluye este bloque tal cual en tu respuesta:\n```prescription-draft\n"
            .json_encode($draft, JSON_UNESCAPED_UNICODE)
            ."\n```";
    }
}
