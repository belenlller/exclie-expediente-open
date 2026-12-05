<?php

namespace App\Http\Controllers\V2;

use App\Domain\Identity\Actions\MergePatientsAction;
use App\Domain\Identity\DTOs\MergePatientsDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\MergePatientsRequest;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/** Fusionar un expediente duplicado desde el expediente (vista previa + fusión). */
class PatientMergeController extends Controller
{
    public function preview(MergePatientsRequest $request, Patient $patient, MergePatientsAction $action): JsonResponse
    {
        return response()->json($action->preview($request->user(), MergePatientsDTO::fromRequest($request)));
    }

    public function store(MergePatientsRequest $request, Patient $patient, MergePatientsAction $action): RedirectResponse
    {
        $result = $action->execute($request->user(), MergePatientsDTO::fromRequest($request), $request);

        return redirect()->route('v2.patients.show', $result['keep'])
            ->with('success', "Expedientes fusionados: {$result['consultations']} consulta(s) pasaron a este expediente.");
    }
}
