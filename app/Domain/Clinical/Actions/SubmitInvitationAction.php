<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\DTOs\QuestionnaireResponseDTO;
use App\Models\QuestionnaireInvitation;
use Illuminate\Support\Facades\DB;

/**
 * Envío final del cuestionario por el cuidador. Sella submitted + trazabilidad (IP/fecha).
 *
 * NO crea consulta ni calcula puntaje: el registro clínico firmado nace cuando el médico
 * revisa e importa (captura-y-firma). Frontera de licencia.
 */
final class SubmitInvitationAction
{
    public function execute(QuestionnaireInvitation $invitation, QuestionnaireResponseDTO $dto, ?string $ip): QuestionnaireInvitation
    {
        return DB::transaction(function () use ($invitation, $dto, $ip) {
            $invitation->forceFill([
                'responses' => $dto->responses,
                'start_items' => $dto->startItems,
                'informant_name' => $dto->informantName,
                'informant_relationship' => $dto->informantRelationship,
                'subject_age_years' => $dto->subjectAgeYears,
                'status' => QuestionnaireInvitation::STATUS_SUBMITTED,
                'submitted_at' => now(),
                'submitted_ip' => $ip,
            ])->save();

            $this->flagCrisisItem($invitation, $dto);

            return $invitation;
        }, attempts: 3);
    }

    /**
     * Ítem centinela de riesgo (p. ej. PHQ-9 ítem 9 = ideación): si el
     * instrumento lo declara en metadata.crisis_item y la respuesta es > 0,
     * se crea bandera de crisis para el médico — SOLO el hecho, sin el
     * contenido del cuestionario (PLAN_ASIA §4.3). Nunca rompe el submit.
     */
    private function flagCrisisItem(QuestionnaireInvitation $invitation, QuestionnaireResponseDTO $dto): void
    {
        try {
            $instrument = $invitation->instrument()->first()
                ?? \App\Models\QuestionnaireInstrument::find($invitation->questionnaire_instrument_id);
            $crisisItem = (int) ($instrument?->metadata['crisis_item'] ?? 0);
            if ($crisisItem <= 0 || ! $invitation->patient_id) {
                return;
            }

            // responses: {subdomain_code: {numero: valor}}
            $value = 0;
            foreach ((array) $dto->responses as $items) {
                if (isset($items[$crisisItem]) || isset($items[(string) $crisisItem])) {
                    $value = max($value, (int) ($items[$crisisItem] ?? $items[(string) $crisisItem]));
                }
            }
            if ($value <= 0) {
                return;
            }

            \App\Models\PsychCrisisFlag::create([
                'organization_id' => $invitation->organization_id,
                'patient_id' => $invitation->patient_id,
                'conversation_id' => 'questionnaire:'.$invitation->id,
                'level' => $value >= 2 ? 'crisis' : 'elevated',
                'detected_at' => now(),
            ]);

            \Illuminate\Support\Facades\Log::warning('Cuestionario: ítem centinela positivo', [
                'invitation_id' => $invitation->id,
                'patient_id' => $invitation->patient_id,
                'instrument' => $instrument?->code,
                'level' => $value >= 2 ? 'crisis' : 'elevated',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Cuestionario: bandera centinela falló (no bloquea submit)', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
