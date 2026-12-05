<?php

namespace App\Http\Controllers\Privacy;

use App\Domain\Privacy\Services\PatientAiPermission;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Para la UI del médico: ¿este paciente se opuso a la IA? Oculta el asistente en su expediente. */
class PatientAiStatusController extends Controller
{
    public function show(Request $request, int $patient): JsonResponse
    {
        $record = Patient::visibleTo($request->user())->whereKey($patient)->firstOrFail();

        return response()->json(['allowed' => PatientAiPermission::allows($record)]);
    }
}
