<?php

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Domain\Clinical\Services\DoctorTeamService;
use App\Models\DoctorTeamMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DoctorTeamController extends Controller
{
    public function index(): Response
    {
        $user = auth()->user();
        $service = app(DoctorTeamService::class);

        $person = fn (?User $u) => $u ? [
            'id'    => $u->id,
            'name'  => trim((string) $u->name),
            'email' => $u->email,
        ] : null;

        $mapped = $service->getActiveMembers($user)->map(fn ($m) => [
            'id'         => $m->id,
            'member'     => [
                'id'    => $m->member->id,
                'name'  => trim($m->member->first_name . ' ' . $m->member->paternal_last_name),
                'email' => $m->member->email,
            ],
            'created_at' => $m->created_at,
        ])->values();

        // Invitaciones: el vínculo no da acceso hasta que el invitado acepta.
        $pendingSent = $service->getPendingSent($user)->map(fn ($m) => [
            'id'         => $m->id,
            'member'     => $person($m->member),
            'created_at' => $m->updated_at,
        ])->values();

        $pendingReceived = $service->getPendingReceived($user)->map(fn ($m) => [
            'id'         => $m->id,
            'principal'  => $person($m->principal),
            'created_at' => $m->updated_at,
        ])->values();

        return Inertia::render('V2/Team/Index', [
            'members'         => $mapped,
            'teamSize'        => $mapped->count(),
            'pendingSent'     => $pendingSent,
            'pendingReceived' => $pendingReceived,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => 'required|email']);

        /** @var User $principal */
        $principal = auth()->user();
        $orgId = (int) ($principal->current_organization_id ?? 0);

        // Solo un usuario que pertenece al mismo establecimiento (H2, 2026-11-28). El mismo mensaje si el correo no
        // existe o es de otro establecimiento, para no revelar cuál de los dos.
        $member = $principal->belongsToOrganization($orgId)
            ? User::where('email', $request->email)->whereHas('organizations', fn ($q) => $q->whereKey($orgId))->first()
            : null;

        if (! $member) {
            return back()->withErrors(['email' => DoctorTeamService::MEMBER_NOT_FOUND]);
        }

        if (! $member->hasRole('Médico')) {
            return back()->withErrors(['email' => 'El usuario no tiene rol de médico']);
        }

        if ($member->id === auth()->id()) {
            return back()->withErrors(['email' => 'No puedes agregarte a ti mismo']);
        }

        // Activo o pendiente: lo resuelve el servicio con el mensaje que corresponde.
        app(DoctorTeamService::class)->addMember(auth()->user(), $member);

        return redirect()->route('v2.team.index')
            ->with('success', 'Invitación enviada. El médico entra a tu equipo cuando la acepte desde «Mi Equipo».');
    }

    public function accept(DoctorTeamMember $invitation): RedirectResponse
    {
        app(DoctorTeamService::class)->acceptInvitation(auth()->user(), $invitation);

        return redirect()->route('v2.team.index')
            ->with('success', 'Te uniste al equipo. Ya ves a los pacientes de quien te invitó.');
    }

    public function decline(DoctorTeamMember $invitation): RedirectResponse
    {
        app(DoctorTeamService::class)->declineInvitation(auth()->user(), $invitation);

        return redirect()->route('v2.team.index')
            ->with('success', 'Invitación rechazada.');
    }

    public function destroy(User $member): RedirectResponse
    {
        $teamMember = DoctorTeamMember::query()
            ->where('principal_user_id', auth()->id())
            ->where('member_user_id', $member->id)
            ->whereIn('status', [DoctorTeamMember::STATUS_ACTIVE, DoctorTeamMember::STATUS_PENDING])
            ->whereNull('removed_at')
            ->first();

        abort_unless($teamMember !== null, 404);

        $wasPending = $teamMember->status === DoctorTeamMember::STATUS_PENDING;
        app(DoctorTeamService::class)->removeMember(auth()->user(), $member);

        return redirect()->route('v2.team.index')
            ->with('success', $wasPending ? 'Invitación cancelada' : 'Médico removido del equipo');
    }
}
