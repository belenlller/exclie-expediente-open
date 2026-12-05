<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Services\ConsultationQuickViewService;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Consultas anteriores de la paciente, consultables desde la consulta abierta (solo lectura). */
class ConsultationQuickViewController extends ClinicalBaseController
{
    public function index(Request $request, Patient $patient, ConsultationQuickViewService $view): JsonResponse
    {
        return response()->json(['consultations' => $view->recent($patient, $request->user(), $request->integer('exclude') ?: null)]);
    }

    public function show(Request $request, Patient $patient, Consultation $consultation, ConsultationQuickViewService $view): JsonResponse
    {
        abort_unless((int) $consultation->patient_id === (int) $patient->id, 404);
        $this->authorize('view', $consultation);
        PatientAccessLogger::log($patient, 'view_consultation', $request);

        return response()->json(['consultation' => $view->detail($consultation)]);
    }
}
