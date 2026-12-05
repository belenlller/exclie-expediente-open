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
        $members = app(DoctorTeamService::class)->getActiveMembers($user);

        $mapped = $members->map(fn ($m) => [
            'id'         => $m->id,
            'member'     => [
                'id'    => $m->member->id,
                'name'  => trim($m->member->first_name . ' ' . $m->member->paternal_last_name),
                'email' => $m->member->email,
            ],
            'created_at' => $m->created_at,
        ])->values();

        return Inertia::render('V2/Team/Index', [
            'members'  => $mapped,
            'teamSize' => $mapped->count(),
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

        $alreadyMember = DoctorTeamMember::active()
            ->where('principal_user_id', auth()->id())
            ->where('member_user_id', $member->id)
            ->exists();

        if ($alreadyMember) {
            return back()->withErrors(['email' => 'Este médico ya es miembro de tu equipo']);
        }

        app(DoctorTeamService::class)->addMember(auth()->user(), $member);

        return redirect()->route('v2.team.index')
            ->with('success', 'Médico agregado al equipo exitosamente');
    }

    public function destroy(User $member): RedirectResponse
    {
        $teamMember = DoctorTeamMember::active()
            ->where('principal_user_id', auth()->id())
            ->where('member_user_id', $member->id)
            ->first();

        abort_unless($teamMember !== null, 404);

        app(DoctorTeamService::class)->removeMember(auth()->user(), $member);

        return redirect()->route('v2.team.index')
            ->with('success', 'Médico removido del equipo');
    }
}
