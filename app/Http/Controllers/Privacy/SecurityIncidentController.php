<?php

namespace App\Http\Controllers\Privacy;

use App\Domain\Privacy\Actions\AddSecurityIncidentNoteAction;
use App\Domain\Privacy\Actions\ChangeSecurityIncidentStatusAction;
use App\Domain\Privacy\Actions\CreateSecurityIncidentAction;
use App\Domain\Privacy\Actions\DecideSecurityIncidentSignificanceAction;
use App\Domain\Privacy\Actions\UpdateSecurityIncidentAction;
use App\Domain\Privacy\DTOs\ChangeSecurityIncidentStatusDTO;
use App\Domain\Privacy\DTOs\DecideSecurityIncidentSignificanceDTO;
use App\Domain\Privacy\DTOs\SaveSecurityIncidentDTO;
use App\Domain\Privacy\Services\SecurityIncidentPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Privacy\AddSecurityIncidentNoteRequest;
use App\Http\Requests\Privacy\ChangeSecurityIncidentStatusRequest;
use App\Http\Requests\Privacy\DecideSecurityIncidentSignificanceRequest;
use App\Http\Requests\Privacy\SaveSecurityIncidentRequest;
use App\Models\SecurityIncident;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Registro de vulneraciones de seguridad (LFPDPPP art. 19). Solo Super Admin: rutas con role y SecurityIncidentPolicy. */
class SecurityIncidentController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SecurityIncident::class);

        $incidents = SecurityIncident::query()
            ->with(['establishments', 'notices'])
            ->orderByRaw("FIELD(status, 'open', 'contained', 'notifying', 'closed')")
            ->orderByDesc('detected_at')
            ->limit(300)
            ->get();

        return Inertia::render('V2/Privacy/Incidents/Index', [
            'incidents' => $incidents->map(fn ($i) => SecurityIncidentPresenter::summary($i))->values(),
            'options' => SecurityIncidentPresenter::options(),
        ]);
    }

    public function show(SecurityIncident $securityIncident): Response
    {
        Gate::authorize('view', $securityIncident);
        $securityIncident->load(['establishments', 'notices', 'events']);

        return Inertia::render('V2/Privacy/Incidents/Show', [
            'incident' => SecurityIncidentPresenter::detail($securityIncident),
            'notices' => SecurityIncidentPresenter::notices($securityIncident),
            'events' => SecurityIncidentPresenter::events($securityIncident),
            'options' => SecurityIncidentPresenter::options(),
        ]);
    }

    public function store(SaveSecurityIncidentRequest $request, CreateSecurityIncidentAction $action): RedirectResponse
    {
        $incident = $action->execute($request->user(), SaveSecurityIncidentDTO::fromRequest($request));

        return redirect()->route('c26.incidents.show', $incident)->with('success', "Vulneración {$incident->folio} registrada.");
    }

    public function update(SaveSecurityIncidentRequest $request, SecurityIncident $securityIncident, UpdateSecurityIncidentAction $action): RedirectResponse
    {
        $action->execute($request->user(), $securityIncident, SaveSecurityIncidentDTO::fromRequest($request));

        return back()->with('success', 'Datos actualizados; el cambio quedó en la bitácora.');
    }

    public function status(ChangeSecurityIncidentStatusRequest $request, SecurityIncident $securityIncident, ChangeSecurityIncidentStatusAction $action): RedirectResponse
    {
        $action->execute($request->user(), $securityIncident, ChangeSecurityIncidentStatusDTO::fromRequest($request));

        return back()->with('success', 'Estado actualizado.');
    }

    public function significance(DecideSecurityIncidentSignificanceRequest $request, SecurityIncident $securityIncident, DecideSecurityIncidentSignificanceAction $action): RedirectResponse
    {
        $action->execute($request->user(), $securityIncident, DecideSecurityIncidentSignificanceDTO::fromRequest($request));

        return back()->with('success', 'Valoración registrada.');
    }

    public function note(AddSecurityIncidentNoteRequest $request, SecurityIncident $securityIncident, AddSecurityIncidentNoteAction $action): RedirectResponse
    {
        $action->execute($request->user(), $securityIncident, trim((string) $request->input('note')));

        return back()->with('success', 'Nota agregada a la bitácora.');
    }
}
