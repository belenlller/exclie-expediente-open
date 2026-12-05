<?php

namespace App\Http\Controllers\Internal;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Clinical\Actions\GetPatientContextAction;
use App\Domain\Clinical\Actions\SaveRadiologyAiReportAction;
use App\Domain\Clinical\Actions\SaveVoiceDictationSessionAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\SaveRadiologyReportRequest;
use App\Http\Requests\Internal\SaveVoiceDictationRequest;
use App\Http\Requests\Internal\TrackVoiceUsageRequest;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\RadiologyUpload;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class VoiceApiController extends Controller
{
    public function __construct(
        private readonly GetPatientContextAction $getPatientContext,
        private readonly SaveVoiceDictationSessionAction $saveVoiceDictation,
        private readonly SaveRadiologyAiReportAction $saveRadiologyReport,
        private readonly AiUsageTracker $usageTracker,
    ) {}

    public function getPatientContext(int $patient): JsonResponse
    {
        $this->authorizePatient($patient);

        // Con el usuario del JWT: sin view_all_consultations solo van sus propias consultas (2026-11-28).
        $context = ($this->getPatientContext)($patient, auth()->user());

        return response()->json($context);
    }

    public function saveVoiceDictation(SaveVoiceDictationRequest $request, int $consultation): JsonResponse
    {
        abort_unless($this->isClinical(), 404);

        // El scope de Consultation deja ver la consulta a quien ve al paciente: el médico con el paciente compartido y
        // el equipo (asistente, enfermería). Escribir el dictado es editar la consulta, así que se pide lo mismo que la
        // pantalla de dictado (VoiceDictationController::start): `update` de ConsultationPolicy, el creador o el médico
        // titular. 404 si no la ve; 403 si la ve pero no la edita (seguimiento 2 de la revisión de seguridad, 2026-11-25).
        $model = Consultation::query()->find($consultation);
        abort_unless($model !== null, 404);
        abort_unless(Gate::allows('update', $model), 403, 'Solo quien creó la consulta o su médico titular puede dictar en ella.');

        $session = ($this->saveVoiceDictation)((int) $model->id, $request->validated(), (int) $request->user()->id);

        return response()->json([
            'success' => true,
            'session_id' => $session->id,
            'session_uuid' => $session->session_uuid,
        ]);
    }

    public function saveRadiologyReport(SaveRadiologyReportRequest $request, int $upload): JsonResponse
    {
        $patientId = (int) (RadiologyUpload::query()->whereKey($upload)->value('patient_id') ?? 0);
        $this->authorizePatient($patientId);

        // La pantalla de informes de radiología (RadiologyReportController::generate) va detrás de
        // ensure.patient.access: acceso directo al paciente (doctor_patient vigente), no basta ser del equipo. Misma
        // regla aquí; que el informe quede a nombre de quien lo pide lo valida SaveRadiologyReportRequest (seguimiento 2
        // de la revisión de seguridad, 2026-11-25).
        $user = $request->user();
        abort_unless(
            $user->hasRole(['Super Admin', 'Administrador'])
                || Patient::query()->findOrFail($patientId)->isAccessibleBy($user),
            403,
            'Ya no tienes acceso a este paciente.'
        );

        $report = ($this->saveRadiologyReport)($upload, $request->validated());

        return response()->json([
            'success' => true,
            'report_id' => $report->id,
        ]);
    }

    public function trackUsage(TrackVoiceUsageRequest $request): JsonResponse
    {
        $userId = (int) $request->input('_microservice_user_id');
        $user = $userId > 0 ? User::find($userId) : null;

        if (! $user) {
            return response()->json(['success' => false, 'error' => 'User not found'], 404);
        }

        $feature = AiFeature::tryFrom($request->validated('feature')) ?? AiFeature::DICTADO_VOZ;

        $this->usageTracker->trackGeminiUsage(
            user: $user,
            usageData: [
                'promptTokenCount' => $request->validated('input_tokens'),
                'candidatesTokenCount' => $request->validated('output_tokens'),
            ],
            feature: $feature,
            modelString: $request->validated('model_string'),
            context: $request->validated('context'),
            responseTimeMs: (int) $request->validated('response_ms', 0),
        );

        return response()->json(['success' => true]);
    }

    /**
     * El usuario del JWT (VerifyMicroserviceJwt lo autentica) debe ser personal clínico y ver al paciente con el mismo
     * scope que en la pantalla. Antes el contexto clínico de cualquier paciente, y la escritura del dictado en cualquier
     * consulta, quedaban al alcance de cualquiera con un token de voz (revisión de seguridad 2026-11-23). 404 para no
     * delatar si el paciente existe.
     */
    private function authorizePatient(int $patientId): void
    {
        // Visible para ese usuario en su establecimiento actual (Patient::visibleTo, o creado por un principal de su
        // equipo): el scope global deja pasar a Super Admin y Administrador de cualquier establecimiento (2026-11-29).
        abort_unless(
            $patientId > 0 && $this->isClinical()
                && app(\App\Domain\Clinical\Services\ConsultationAccessGuard::class)->patientIsVisible(auth()->user(), $patientId),
            404
        );
    }

    /** Personal clínico: del establecimiento (access-clinical) y con rol clínico para la IA (ia-clinica, 2026-11-29). */
    private function isClinical(): bool
    {
        return Gate::allows('access-clinical') && Gate::allows('ia-clinica');
    }
}
