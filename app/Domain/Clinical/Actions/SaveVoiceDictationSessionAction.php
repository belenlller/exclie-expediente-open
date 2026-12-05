<?php

namespace App\Domain\Clinical\Actions;

use App\Models\Consultation;
use App\Models\VoiceDictationSession;
use App\Models\VoiceGeneratedDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SaveVoiceDictationSessionAction
{
    public function __construct(
        private readonly ApplyVoiceDictationToConsultationAction $applyToConsultation,
    ) {}

    /**
     * @param  int  $dictatedByUserId  quien dictó (el usuario del JWT, ya autorizado a editar la consulta)
     */
    public function __invoke(int $consultationId, array $data, int $dictatedByUserId): VoiceDictationSession
    {
        return DB::transaction(function () use ($consultationId, $data, $dictatedByUserId) {
            // Primero el candado de la consulta, antes de cualquier otra lectura de la transacción: así la versión
            // previa y su número se leen ya con el candado puesto (mismo orden que la edición en pantalla).
            $consultation = Consultation::query()->lockForUpdate()->findOrFail($consultationId);

            $session = VoiceDictationSession::where('consultation_id', $consultationId)
                ->where('session_uuid', $data['session_id'])
                ->first();

            if (! $session) {
                // El paciente es siempre el de la consulta y la sesión es de quien dictó, como en
                // VoiceDictationController::start. Antes quedaba a nombre del creador de la consulta aunque dictara otro
                // (seguimiento 2 de la revisión de seguridad, 2026-11-25).
                $session = VoiceDictationSession::create([
                    'session_uuid' => $data['session_id'] ?? (string) Str::uuid(),
                    'consultation_id' => $consultationId,
                    'patient_id' => $consultation->patient_id,
                    'doctor_user_id' => $dictatedByUserId,
                    'audio_gcs_uri' => '',
                    'transcription_raw' => '',
                    'ai_provider' => 'pending',
                    'ai_model' => 'pending',
                    'status' => 'pending',
                ]);
            }

            $structured = $data['structured_documents'] ?? [];

            $session->update([
                'audio_gcs_uri' => $data['audio_gcs_uri'],
                'transcription_raw' => $data['transcription'],
                'ai_provider' => $data['ai_metadata']['provider'],
                'ai_model' => $data['ai_metadata']['model'],
                'ai_tokens_used' => $data['ai_metadata']['tokens_used'],
                'ai_latency_ms' => $data['ai_metadata']['latency_ms'],
                'ai_alerts' => $structured['alerts'] ?? [],
                'ai_confidence' => $structured['ai_confidence'] ?? null,
                'status' => 'completed',
            ]);

            $documentMap = [
                'soap_note' => $structured['soap_note'] ?? null,
                'prescription' => $structured['prescriptions'] ?? null,
                'patient_indications' => isset($structured['patient_indications'])
                    ? ['text' => $structured['patient_indications']]
                    : null,
                'study_request' => $structured['study_requests'] ?? null,
                'disability_certificate' => $structured['disability_certificate'] ?? null,
                'referral' => $structured['referrals'] ?? null,
            ];

            foreach ($documentMap as $type => $content) {
                if ($content) {
                    VoiceGeneratedDocument::create([
                        'voice_session_id' => $session->id,
                        'document_type' => $type,
                        'content' => $content,
                        'original_ai_content' => $content,
                    ]);
                }
            }

            try {
                ($this->applyToConsultation)($consultationId, $structured, $dictatedByUserId);
            } catch (\Throwable $e) {
                // Sin el mensaje completo: el de una QueryException trae los valores del INSERT (la consulta entera).
                Log::warning('voice.apply_to_consultation_failed', [
                    'consultation_id' => $consultationId,
                    'session_id' => $session->id,
                    'error' => \App\Domain\Clinical\Services\CadenaDeHuellas::mensaje($e),
                ]);
            }

            return $session;
        }, attempts: 3);
    }
}
