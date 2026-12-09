<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\Actions\DeleteConsultationAction;
use App\Domain\Clinical\Actions\UpdateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Services\ClinicalAiAccess;
use App\Http\Requests\Clinical\ConsultationStoreRequest;
use App\Http\Requests\Clinical\ConsultationUpdateRequest;
use App\Http\Requests\Clinical\DestroyConsultationRequest;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\MedicalService;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class PatientConsultationController extends ClinicalBaseController
{
    public function index(Patient $patient): Response
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        // La lista mandaba todas las consultas del paciente con su contenido completo, también a un médico invitado
        // sin view_all_consultations. Misma regla que el expediente, el Residente y el MCP: sin ese permiso, solo las
        // consultas que él escribió.
        $ownerId = app(ClinicalAiAccess::class)->consultationOwnerFilter($patient, auth()->user());

        $consultations = Consultation::query()
            ->where('organization_id', $orgId)
            ->where('patient_id', $patient->id)
            ->when($ownerId !== null, fn ($q) => $q->where('created_by_user_id', $ownerId))
            ->with(['doctor:id,first_name,paternal_last_name,maternal_last_name'])
            ->orderByDesc('consulted_at')
            ->get();

        $doctors = Doctor::query()
            ->where('organization_id', $orgId)
            ->orderBy('paternal_last_name')
            ->get(['id', 'first_name', 'paternal_last_name', 'maternal_last_name']);

        return Inertia::render('Clinical/Patients/Consultations/Index', [
            'patient' => $patient->only(['id', 'public_id', 'first_name', 'paternal_last_name', 'maternal_last_name']),
            'consultations' => $consultations,
            'doctors' => $doctors,
        ]);
    }

    public function create(Patient $patient, Request $request): Response
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        $appointmentId = $request->query('appointment_id');

        Log::info('PatientConsultationController::create called', [
            'patient_id' => $patient->id,
            'appointment_id' => $appointmentId,
        ]);

        $patient->load(['antecedents' => function ($query) {
            $query->orderBy('antecedent_type')->orderBy('created_at');
        }]);

        $doctors = Doctor::query()
            ->where('organization_id', $orgId)
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'paternal_last_name', 'maternal_last_name', 'specialty']);

        $historicalDiagnoses = $patient->allDiagnoses();
        $doctorId = auth()->user()?->doctor?->id;
        $isFirstTime = ! Consultation::where('patient_id', $patient->id)
            ->where('organization_id', $orgId)
            ->when($doctorId, fn ($q) => $q->where('doctor_id', $doctorId))
            ->exists();

        // Auto-seed default services
        $defaultServices = ['Consulta de Primera Vez', 'Consulta Subsecuente'];
        foreach ($defaultServices as $serviceName) {
            MedicalService::firstOrCreate(
                ['user_id' => auth()->id(), 'name' => $serviceName, 'type' => 'service'],
                ['price' => 100.00, 'code' => strtoupper(substr($serviceName, 0, 4)).'-001'],
            );
        }

        $services = MedicalService::query()
            ->where('user_id', auth()->id())
            ->where('type', 'service')
            ->orderBy('name')
            ->get();

        $consultationCount = Consultation::where('patient_id', $patient->id)
            ->where('specialty_code', 'nutrition_bariatric')
            ->count();

        return Inertia::render('Clinical/Patients/Consultations/Create', [
            'patient' => $patient,
            'doctors' => $doctors,
            'appointmentId' => $appointmentId,
            'historicalDiagnoses' => $historicalDiagnoses,
            'isFirstTime' => $isFirstTime,
            'services' => $services,
            'consultation_count' => $consultationCount,
            'allergyState' => app(\App\Domain\Clinical\Services\PatientAllergyStatusService::class)->forConsultationForm($patient),
        ]);
    }

    public function store(ConsultationStoreRequest $request, Patient $patient, CreateConsultationAction $action): RedirectResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);

        $dto = ConsultationDTO::fromRequest($request, $orgId, $patient->id);
        $consultation = $action->execute($dto);

        // Save uploaded files (not part of DTO since they're UploadedFile objects)
        $this->saveUploadedFiles($request, $consultation, $patient);

        $showRoute = $this->isV2() ? 'v2.consultations.show' : 'clinical.consultations.show';

        return redirect()->route($showRoute, $consultation)
            ->with('success', 'Consulta guardada exitosamente. Ya puedes imprimir documentos.');
    }

    public function update(
        ConsultationUpdateRequest $request,
        Patient $patient,
        Consultation $consultation,
        UpdateConsultationAction $action,
    ): RedirectResponse {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);
        abort_unless((int) $consultation->organization_id === $orgId && (int) $consultation->patient_id === (int) $patient->id, 404);
        // H3 (2026-11-28): el editor rápido sigue el mismo camino que ConsultationController::update: edita el autor o
        // el médico titular, la versión previa guarda el motivo (obligatorio pasadas 24 h) y queda en la bitácora.
        $this->authorize('update', $consultation);

        $dto = ConsultationDTO::fromRequest($request, $orgId, $patient->id);
        $action->execute($consultation, $dto, $request->validated('edit_reason'));

        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('consultation.updated', $consultation, $request, [
            'version' => (int) $consultation->versions()->max('version'),
            'edit_reason' => $request->validated('edit_reason'),
            'via' => 'editor_rapido',
        ]);

        $indexRoute = $this->isV2() ? 'v2.patients.consultations.index' : 'clinical.patients.consultations.index';

        return redirect()->route($indexRoute, $patient);
    }

    public function destroy(DestroyConsultationRequest $request, Patient $patient, Consultation $consultation, DeleteConsultationAction $action): RedirectResponse
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $patient->organization_id === $orgId, 404);
        abort_unless((int) $consultation->organization_id === $orgId && (int) $consultation->patient_id === (int) $patient->id, 404);

        // NOM-004: motivo obligatorio + autor; SoftDelete (el registro permanece)
        $action->execute($consultation, $request->user(), $request->validated('deleted_reason'));
        \App\Domain\Clinical\Services\ClinicalAuditLogger::log('consultation.deleted', $consultation, $request, ['deleted_reason' => $request->validated('deleted_reason')]);

        $indexRoute = $this->isV2() ? 'v2.patients.consultations.index' : 'clinical.patients.consultations.index';

        return redirect()->route($indexRoute, $patient);
    }

    // ── Helpers ─────────────────────────────────────────

    private function saveUploadedFiles(ConsultationStoreRequest $request, Consultation $consultation, Patient $patient): void
    {
        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $path = $file->store('consultations', 'public');
                $consultation->files()->create([
                    'file_path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                    'file_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                ]);
            }
        }

        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $photo) {
                $path = $photo->store("patients/{$patient->id}/consultations", 'public');
                $consultation->images()->create([
                    'path' => $path,
                    'notes' => 'Foto de consulta',
                ]);
            }
        }
    }
}
