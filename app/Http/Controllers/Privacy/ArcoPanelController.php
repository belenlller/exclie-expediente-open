<?php

namespace App\Http\Controllers\Privacy;

use App\Domain\Privacy\Actions\RespondArcoRequestAction;
use App\Domain\Privacy\DTOs\RespondArcoRequestDTO;
use App\Domain\Privacy\Services\PatientPrivacyOverview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Privacy\RespondArcoRequestRequest;
use App\Models\ArcoRequest;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Panel ARCO: el médico titular atiende las solicitudes de sus pacientes; Super Admin ve todas y vigila plazos. */
class ArcoPanelController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $isSuperAdmin = $user->hasRole('Super Admin');
        abort_unless($isSuperAdmin || $user->hasAnyRole(['Médico', 'Medico']), 403);

        $requests = ArcoRequest::query()
            ->when(! $isSuperAdmin, fn ($q) => $q->where('responsible_user_id', $user->id))
            ->with(['events:id,arco_request_id,event,note,created_at', 'responsible:id,name'])
            ->orderByRaw("FIELD(status, 'received', 'answered', 'completed')")
            ->orderBy('response_due_on')
            ->limit(200)
            ->get();
        // El nombre se lee sin el scope de visibilidad: la solicitud ya está asignada a este médico (o es Super Admin).
        $names = Patient::withoutGlobalScopes()->whereIn('id', $requests->pluck('patient_id'))->get()->mapWithKeys(fn ($p) => [$p->id => $p->full_name]);

        return Inertia::render('V2/Privacy/ArcoPanel', [
            'isSuperAdmin' => $isSuperAdmin,
            'requests' => $requests->map(fn (ArcoRequest $a) => PatientPrivacyOverview::arcoArray($a) + [
                'patient_name' => $names[$a->patient_id] ?? null,
                'patient_id' => $a->patient_id,
                'responsible' => $a->responsible?->name,
                'revoke_access_user' => isset($a->meta['revoke_access_user_id'])
                    ? User::withTrashed()->whereKey($a->meta['revoke_access_user_id'])->value('name') : null,
            ])->values(),
        ]);
    }

    public function update(RespondArcoRequestRequest $request, ArcoRequest $arcoRequest, RespondArcoRequestAction $action): RedirectResponse
    {
        $action->execute($request->user(), $arcoRequest, RespondArcoRequestDTO::fromRequest($request));

        return back()->with('success', 'Solicitud actualizada; el paciente ya fue notificado.');
    }
}
