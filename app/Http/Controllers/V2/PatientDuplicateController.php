<?php

namespace App\Http\Controllers\V2;

use App\Domain\Identity\Services\PatientDuplicateDetector;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\CheckPatientDuplicatesRequest;
use Illuminate\Http\JsonResponse;

/**
 * Aviso de posible duplicado en el alta V2. Solo devuelve datos de los pacientes que el usuario
 * ya puede ver; de los demás, únicamente cuántos hay.
 */
class PatientDuplicateController extends Controller
{
    public function check(CheckPatientDuplicatesRequest $request, PatientDuplicateDetector $detector): JsonResponse
    {
        $user = $request->user();

        return response()->json($detector->findForNewPatient((int) $user->current_organization_id, $request->validated(), $user));
    }
}
