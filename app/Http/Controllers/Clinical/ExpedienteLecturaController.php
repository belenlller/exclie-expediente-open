<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Services\ConsultationReadingService;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lectura de una consulta sin salir del expediente (solo lectura). Misma autorización que la vista de la
 * consulta (ConsultationPolicy::view) y la lectura queda en la bitácora del expediente.
 */
class ExpedienteLecturaController extends ClinicalBaseController
{
    public function show(Request $request, Patient $patient, Consultation $consultation, ConsultationReadingService $lectura): JsonResponse
    {
        abort_unless((int) $patient->organization_id === $this->currentOrganizationId(), 404);
        abort_unless((int) $consultation->patient_id === (int) $patient->id, 404);
        $this->authorize('view', $consultation);
        PatientAccessLogger::log($patient, 'view_consultation', $request);

        return response()->json(['consultation' => $lectura->detail($consultation)]);
    }
}
