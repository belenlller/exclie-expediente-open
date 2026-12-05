<?php

namespace App\Http\Controllers\Clinical;

use App\Http\Requests\StoreConsultationDiagnosisRequest;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use Illuminate\Http\JsonResponse;

class ConsultationDiagnosisController extends ClinicalBaseController
{
    public function index(Consultation $consultation): JsonResponse
    {
        $this->authorizeOrg($consultation);
        // H8 (2026-11-28): paciente visible para quien lee, además del establecimiento.
        abort_unless(auth()->user()->can('readRecord', $consultation), 404);

        return response()->json(
            $consultation->diagnoses()->orderByDesc('is_primary')->get()
        );
    }

    public function store(StoreConsultationDiagnosisRequest $request, Consultation $consultation): JsonResponse
    {
        $this->authorizeOrg($consultation);
        // H5 (2026-11-28): los diagnósticos de la consulta los maneja su autor o el médico titular.
        $this->authorize('manageDiagnoses', $consultation);
        $data = $request->validated();

        // If marking as primary, unset other primaries
        if (! empty($data['is_primary'])) {
            $consultation->diagnoses()->update(['is_primary' => false]);
        }

        $diagnosis = $consultation->diagnoses()->create($data);

        return response()->json($diagnosis, 201);
    }

    public function update(StoreConsultationDiagnosisRequest $request, Consultation $consultation, ConsultationDiagnosis $diagnosis): JsonResponse
    {
        $this->authorizeOrg($consultation);
        $this->authorize('manageDiagnoses', $consultation);
        $this->ensureDiagnosisOfConsultation($consultation, $diagnosis);
        $data = $request->validated();

        if (! empty($data['is_primary'])) {
            $consultation->diagnoses()
                ->where('id', '!=', $diagnosis->id)
                ->update(['is_primary' => false]);
        }

        $diagnosis->update($data);

        return response()->json($diagnosis);
    }

    public function destroy(Consultation $consultation, ConsultationDiagnosis $diagnosis): JsonResponse
    {
        // Igual que store/update (StoreConsultationDiagnosisRequest): solo personal clínico.
        abort_unless(auth()->user()?->can('access-clinical'), 403);
        $this->authorizeOrg($consultation);
        $this->authorize('manageDiagnoses', $consultation);
        $this->ensureDiagnosisOfConsultation($consultation, $diagnosis);
        $diagnosis->delete();

        return response()->json(null, 204);
    }

    private function authorizeOrg(Consultation $consultation): void
    {
        $orgId = $this->currentOrganizationId();
        abort_unless((int) $consultation->organization_id === $orgId, 404);
    }

    /**
     * El {diagnosis} de la URL debe ser de la {consultation} (a la que ya se validó acceso). ConsultationDiagnosis no
     * tiene scope de visibilidad propio: sin esto, desde una consulta propia se editaba o borraba el diagnóstico de
     * cualquier otra consulta por su id (revisión de seguridad 2026-11-23).
     */
    private function ensureDiagnosisOfConsultation(Consultation $consultation, ConsultationDiagnosis $diagnosis): void
    {
        abort_unless((int) $diagnosis->consultation_id === (int) $consultation->id, 404);
    }
}
