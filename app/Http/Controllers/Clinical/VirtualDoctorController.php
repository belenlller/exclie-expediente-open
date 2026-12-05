<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Domain\Clinical\Services\VirtualDoctorAiService;
use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class VirtualDoctorController extends ClinicalBaseController
{
    public const NOT_SAVED_NOTICE = 'Aviso: esta respuesta no quedó guardada en la consulta. Solo quien la escribió o su médico titular puede guardar respuestas en ella.';

    public function ask(Request $request, Patient $patient, VirtualDoctorAiService $ai): JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        $this->ensureUserCanAccessPatient($patient);

        $validated = $request->validate([
            'question' => 'required|string|max:2000',
            'include_context' => 'nullable|boolean',
        ]);

        $includeContext = (bool) ($validated['include_context'] ?? false);

        // Sin view_all_consultations, al modelo solo van las consultas que el usuario escribió, como en el expediente y
        // en la vía de la consulta (revisión de acceso a la IA, 2026-11-28).
        $currentUser = $request->user();
        $historyOwnerUserId = $this->canViewAllConsultations($patient, $currentUser) ? null : (int) $currentUser->id;

        // Bitácora antes de llamar a la IA: el contexto sale en la llamada, así que la lectura queda aunque la IA o el
        // registro de uso fallen después.
        PatientAccessLogger::log($patient, 'ai_read', $request, PatientAccessLogger::VIA_DOCTOR_VIRTUAL,
            $includeContext ? 'ask:con_contexto' : 'ask:sin_contexto');

        try {
            $answer = $ai->ask(
                $validated['question'],
                $patient,
                $includeContext,
                $historyOwnerUserId
            );

            if ($usage = $ai->getLastUsage()) {
                app(AiUsageTracker::class)->trackGeminiUsage(
                    user: $request->user(),
                    usageData: $usage,
                    feature: AiFeature::CHAT_MEDICO,
                    modelString: $ai->getLastUsedModel() ?? config('services.gemini.model', 'gemini-2.5-flash'),
                    context: "paciente:{$patient->id}",
                );
            }

            return response()->json([
                'success' => true,
                'answer' => $answer,
            ]);
        } catch (\Throwable $exception) {
            Log::error('VirtualDoctor AI ask failed', [
                'patient_id' => $patient->id,
                'user_id' => auth()->id(),
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'El servicio de IA no está disponible en este momento. Por favor intente más tarde.',
            ], 422);
        }
    }

    public function askForConsultation(Request $request, Consultation $consultation, VirtualDoctorAiService $ai): JsonResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);

        $consultation->loadMissing(['patient', 'doctor', 'diagnoses', 'service']);
        abort_unless($consultation->patient, 404);

        $this->ensureUserCanAccessPatient($consultation->patient);

        /** @var \App\Models\User $currentUser */
        $currentUser = auth()->user();
        $canViewAll = $this->canViewAllConsultations($consultation->patient, $currentUser);

        if (! $canViewAll && (int) ($consultation->created_by_user_id ?? 0) !== (int) $currentUser->id) {
            abort(403);
        }

        $validated = $request->validate([
            'question' => 'required|string|max:2000',
            'include_context' => 'nullable|boolean',
        ]);

        // For consultation workflows, full clinical context is mandatory.
        $includeContext = true;

        // H14 (2026-11-28): solo quien puede editar la consulta (autor o médico titular) guarda la respuesta en ella.
        $saved = $currentUser->can('update', $consultation);
        // Bitácora antes de llamar a la IA: la consulta y su contexto salen en la llamada, así que la lectura queda aunque
        // la IA o el registro de uso fallen después. Si la respuesta se guardó lo dice su renglón de acción.
        PatientAccessLogger::log((int) $consultation->patient_id, 'ai_read', $request, PatientAccessLogger::VIA_DOCTOR_VIRTUAL,
            $saved ? 'consulta:puede_guardar' : 'consulta:sin_guardar');

        try {
            $answer = $ai->askForConsultation(
                $validated['question'],
                $consultation,
                $includeContext,
                $canViewAll ? null : (int) $currentUser->id
            );

            if ($usage = $ai->getLastUsage()) {
                app(AiUsageTracker::class)->trackGeminiUsage(
                    user: $request->user(),
                    usageData: $usage,
                    feature: AiFeature::CHAT_MEDICO,
                    modelString: $ai->getLastUsedModel() ?? config('services.gemini.model', 'gemini-2.5-flash'),
                    context: "consulta:{$consultation->id},paciente:{$consultation->patient_id}",
                );
            }

            // Persist the AI response in the consultation, solo si quien pregunta puede editarla; a los demás se les
            // responde sin escribir en la consulta de otro médico, y se les dice.
            if ($saved) {
                $existingNotes = $consultation->virtual_doctor_notes ?? '';
                $timestamp = now()->timezone(orgTimezone())->format('d/m/Y H:i');
                $newEntry = "--- Consulta IA ({$timestamp}) ---\n**Pregunta:** {$validated['question']}\n\n{$answer}\n\n";
                $consultation->forceFill([
                    'virtual_doctor_notes' => $newEntry.$existingNotes,
                ])->save();
                // Escribió su respuesta en la consulta: un renglón de acción, sin el texto.
                ClinicalAuditLogger::log('consultation.virtual_doctor_note', $consultation, $request, [
                    'paciente_id' => (int) $consultation->patient_id,
                    'via' => PatientAccessLogger::VIA_DOCTOR_VIRTUAL,
                ]);
            }
            $notice = $saved ? null : self::NOT_SAVED_NOTICE;

            return response()->json([
                'success' => true,
                // La pantalla pinta `answer`: el aviso va también dentro para que se vea sin cambiar el frontend.
                'answer' => $notice === null ? $answer : $answer."\n\n_".$notice.'_',
                'saved' => $saved,
                'saved_notice' => $notice,
                'context_mode' => 'full_required',
            ]);
        } catch (\Throwable $exception) {
            Log::error('VirtualDoctor AI askForConsultation failed', [
                'consultation_id' => $consultation->id,
                'patient_id' => $consultation->patient_id,
                'user_id' => auth()->id(),
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'El servicio de IA no está disponible en este momento. Por favor intente más tarde.',
            ], 422);
        }
    }

    private function ensureUserCanAccessPatient(Patient $patient): void
    {
        $userId = $this->getPatientFilterUserId();
        if ($userId === null) {
            return;
        }

        $hasAccess = (int) $patient->created_by_user_id === $userId
            || $patient->doctors()
                ->where('users.id', $userId)
                ->exists();

        abort_unless($hasAccess, 403);
    }

    private function canViewAllConsultations(Patient $patient, \App\Models\User $user): bool
    {
        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return true;
        }

        if ((int) $patient->created_by_user_id === (int) $user->id) {
            return true;
        }

        $existingPivot = $patient->doctors()
            ->where('users.id', $user->id)
            ->first();

        if (! $existingPivot) {
            return false;
        }

        $permissions = [];
        if (! empty($existingPivot->pivot->permissions)) {
            $decoded = json_decode($existingPivot->pivot->permissions, true);
            $permissions = is_array($decoded) ? $decoded : [];
        }

        return ! empty($permissions['view_all_consultations']);
    }
}
