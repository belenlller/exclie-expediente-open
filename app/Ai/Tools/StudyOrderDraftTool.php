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
 * Prepara un BORRADOR de orden(es) de estudio ligado a una consulta
 * EXISTENTE del paciente (trazabilidad NOM-004). Mismas reglas que la
 * tool de recetas: solo consultas en ventana de edición; el médico confirma.
 */
class StudyOrderDraftTool implements Tool
{
    public function __construct(
        private readonly User $doctor,
        private readonly Patient $patient,
    ) {}

    public function description(): string
    {
        return 'Prepara el borrador de una o más órdenes de estudio (laboratorio, imagen) '
            .'ligadas a una consulta EXISTENTE del paciente (pide antes al médico a qué '
            .'consulta ligarlas; los IDs vienen en la tool de contexto). Si quiere consulta '
            .'nueva, usa la tool de borrador de consulta. Después de llamarla, copia el '
            .'bloque ```study-order-draft ...``` que devuelve EXACTAMENTE como viene.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'consultation_id' => $schema->integer()
                ->description('ID de la consulta existente a la que se ligan las órdenes')
                ->required(),
            'study_orders' => $schema->array()->items($schema->object(fn ($s) => [
                'study_name' => $s->string()->required(),
                'instructions' => $s->string()->description('Indicaciones, ej. ayuno de 8 horas'),
                'type' => $s->string()->enum(['Laboratorio', 'Gabinete'])->description('Laboratorio o Gabinete (imagen, ECG, endoscopía)'),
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
                    .'Ofrece al médico: agregar la orden con el botón Editar de la consulta (pide el motivo y '
                    .'guarda la versión anterior) o registrarla en una consulta nueva.',
            ], JSON_UNESCAPED_UNICODE);
        }

        $items = collect($request['study_orders'] ?? [])
            ->filter(fn ($o) => ! empty($o['study_name']))
            ->values();

        if ($items->isEmpty()) {
            return json_encode(['error' => 'El borrador necesita al menos un estudio.'], JSON_UNESCAPED_UNICODE);
        }

        $draft = [
            'type' => 'study_order_draft',
            'patient_id' => $this->patient->id,
            'patient_name' => trim("{$this->patient->first_name} {$this->patient->paternal_last_name}"),
            'consultation_id' => $consultation->id,
            'consultation_label' => trim(($consultation->consulted_at?->format('Y-m-d') ?? '').' · '.mb_substr((string) $consultation->reason, 0, 60)),
            'study_orders' => $items,
        ];

        return "Borrador de órdenes listo. Incluye este bloque tal cual en tu respuesta:\n```study-order-draft\n"
            .json_encode($draft, JSON_UNESCAPED_UNICODE)
            ."\n```";
    }
}
