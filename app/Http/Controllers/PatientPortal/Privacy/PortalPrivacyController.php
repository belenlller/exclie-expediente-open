<?php

namespace App\Http\Controllers\PatientPortal\Privacy;

use App\Domain\Privacy\Actions\CreateArcoRequestAction;
use App\Domain\Privacy\Actions\UpdatePatientConsentAction;
use App\Domain\Privacy\DTOs\CreateArcoRequestDTO;
use App\Domain\Privacy\DTOs\UpdatePatientConsentDTO;
use App\Domain\Privacy\Services\PatientPortalRollout;
use App\Domain\Privacy\Services\PatientPrivacyOverview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Privacy\StoreArcoRequestRequest;
use App\Http\Requests\Privacy\UpdatePatientConsentRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** "Mi privacidad" del portal: consentimientos, oposición a IA, ARCO y quién vio mi expediente. */
class PortalPrivacyController extends Controller
{
    public function show(Request $request, PatientPrivacyOverview $overview): Response
    {
        return Inertia::render('V2/PatientPortal/Privacy/Index', $overview->for($request->user(), $this->patient($request)));
    }

    public function updateConsent(UpdatePatientConsentRequest $request, UpdatePatientConsentAction $action): RedirectResponse
    {
        $this->patient($request);
        $action->execute($request->user(), $request->user()->patientRecords()->get(), UpdatePatientConsentDTO::fromRequest($request));

        return back()->with('success', 'Guardamos tu decisión. Puedes cambiarla cuando quieras.');
    }

    public function storeArco(StoreArcoRequestRequest $request, CreateArcoRequestAction $action): RedirectResponse
    {
        $arco = $action->execute($request->user(), $this->patient($request), CreateArcoRequestDTO::fromRequest($request));

        return back()->with('success', "Recibimos tu solicitud con folio {$arco->folio}.");
    }

    private function patient(Request $request): Patient
    {
        return PatientPortalRollout::vaultPatientFor($request->user()) ?? abort(404);
    }
}
