<?php

namespace App\Http\Controllers\PatientPortal;

use App\Domain\Clinical\Actions\SavePatientIntakeStepAction;
use App\Domain\Clinical\DTOs\SavePatientIntakeStepDTO;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientIntakeService;
use App\Domain\Privacy\Services\SimplifiedNotice;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientPortal\SavePatientIntakeStepRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Mi historia clínica": cuestionario de entrada del paciente (asistente por
 * pasos, reanudable). Disponible para pacientes que se registran solos y para
 * los que ya tenían portal (prellenado con lo que haya en su expediente).
 */
class PatientIntakeController extends Controller
{
    public function show(Request $request, PatientIntakeService $intake): Response
    {
        $user = $request->user();

        return Inertia::render('V2/PatientPortal/Intake', $intake->screenData(
            SavePatientIntakeStepAction::resolvePatient($user),
            $user->name,
        ) + ['aviso_simplificado' => SimplifiedNotice::htmlFor($user)]);
    }

    public function save(SavePatientIntakeStepRequest $request, SavePatientIntakeStepAction $action): RedirectResponse
    {
        $dto = SavePatientIntakeStepDTO::fromRequest($request);
        $action->execute($dto);
        if ($patient = SavePatientIntakeStepAction::resolvePatient($request->user())) {
            ClinicalAuditLogger::log('patient.intake_step', $patient, $request, ['paso' => $dto->step ?? null, 'via' => 'portal']);
        }

        return back()->with('success', 'Guardado.');
    }
}
