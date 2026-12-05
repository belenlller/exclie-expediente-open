<?php

namespace App\Http\Controllers\Privacy;

use App\Domain\Privacy\Actions\GenerateSecurityIncidentNoticeAction;
use App\Domain\Privacy\Actions\RecordSecurityIncidentNoticeDeliveryAction;
use App\Domain\Privacy\DTOs\GenerateSecurityIncidentNoticeDTO;
use App\Domain\Privacy\DTOs\RecordSecurityIncidentNoticeDeliveryDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Privacy\GenerateSecurityIncidentNoticeRequest;
use App\Http\Requests\Privacy\RecordSecurityIncidentNoticeDeliveryRequest;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentNotice;
use Illuminate\Http\RedirectResponse;

/** Avisos de una vulneración: se generan y se registra su envío. El sistema no envía nada por su cuenta. */
class SecurityIncidentNoticeController extends Controller
{
    public function store(GenerateSecurityIncidentNoticeRequest $request, SecurityIncident $securityIncident, GenerateSecurityIncidentNoticeAction $action): RedirectResponse
    {
        $action->execute($request->user(), $securityIncident, GenerateSecurityIncidentNoticeDTO::fromRequest($request));

        return back()->with('success', 'Aviso generado. Revísalo, envíalo tú y después registra el envío.');
    }

    public function delivery(RecordSecurityIncidentNoticeDeliveryRequest $request, SecurityIncident $securityIncident, SecurityIncidentNotice $notice, RecordSecurityIncidentNoticeDeliveryAction $action): RedirectResponse
    {
        $action->execute($request->user(), $securityIncident, $notice, RecordSecurityIncidentNoticeDeliveryDTO::fromRequest($request));

        return back()->with('success', 'Envío registrado.');
    }
}
