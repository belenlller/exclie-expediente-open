<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\Services\AiCreditService;
use App\Domain\Identity\Actions\CreateUserAction;
use App\Domain\Identity\Services\AdminActionAuditLogger;
use App\Domain\Identity\Services\RedisSessionRevoker;
use App\Domain\Identity\Services\UserActivityMetricsService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserLoginLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    private const TEAM_ROLES = ['Asistente', 'Enfermería'];

    private const MEDICO_ROLES = ['Médico', 'Medico'];

    public function index(Request $request, UserActivityMetricsService $metricsService)
    {
        $currentUser = $request->user();
        $orgId = $currentUser?->current_organization_id;
        $isCurrentSuperAdmin = (bool) $currentUser?->hasRole('Super Admin');
        $isCurrentMedico = $this->isMedico($currentUser);

        $query = User::with(['roles', 'subscriptions', 'assignedDoctor:id,name,email', 'customization:id,user_id', 'aiWallet:id,user_id,balance,grace_limit'])
            ->orderBy('created_at', 'desc');

        if (! $isCurrentSuperAdmin) {
            // Sin establecimiento actual no se filtraba nada y un Administrador listaba a los usuarios de todos los
            // establecimientos. Ahora solo se ve a sí mismo.
            $orgId
                ? $query->where('current_organization_id', $orgId)
                : $query->where('users.id', $currentUser?->id ?? 0);
        }

        if (! $isCurrentSuperAdmin) {
            $query->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'));
        }

        if (! $isCurrentSuperAdmin && $isCurrentMedico) {
            $query->where(function ($q) use ($currentUser) {
                $q->where('users.id', $currentUser->id)
                    ->orWhere('users.assigned_doctor_user_id', $currentUser->id);
            });
        } elseif (! $isCurrentSuperAdmin && ! $currentUser?->hasAnyRole(['Administrador', 'admin'])) {
            $query->where('users.id', $currentUser?->id ?? 0);
        }

        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $allowedRoleNames = $this->allowedRoleNamesFor($currentUser);
        $roles = Role::query()
            ->when(! empty($allowedRoleNames), fn ($q) => $q->whereIn('name', $allowedRoleNames))
            ->when(empty($allowedRoleNames), fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('name')
            ->get(['id', 'name']);

        $doctorsQuery = User::query()->select('id', 'name', 'email');
        if (! $isCurrentSuperAdmin && $isCurrentMedico) {
            $doctorsQuery->whereKey($currentUser->id);
        } else {
            $doctorsQuery
                ->when(! $isCurrentSuperAdmin, fn ($q) => $q->where('current_organization_id', $orgId ?: 0))
                ->whereHas('roles', fn ($q) => $q->whereIn('name', self::MEDICO_ROLES))
                ->when(! $isCurrentSuperAdmin, fn ($q) => $q->whereDoesntHave('roles', fn ($r) => $r->where('name', 'Super Admin')))
                ->orderBy('name');
        }

        $paginated = $query->paginate(10)->withQueryString();

        if ($isCurrentSuperAdmin) {
            $paginated->getCollection()->each(function (User $user) use ($metricsService) {
                $user->activity_metrics = $metricsService->forUser($user);
            });
        }

        return Inertia::render('Admin/Users/Index', [
            'users' => $paginated,
            'filters' => $request->only('search'),
            'roles' => $roles,
            'doctors' => $doctorsQuery->get(),
            'is_super_admin' => $isCurrentSuperAdmin,
        ]);
    }

    public function store(Request $request, CreateUserAction $action)
    {
        $creator = $request->user();
        $allowedRoleNames = $this->allowedRoleNamesFor($creator);
        abort_if(empty($allowedRoleNames), 403, 'No tienes permisos para crear usuarios.');

        // La cuenta nueva nace en el establecimiento actual de quien la crea; sin uno propio, solo Super Admin.
        $creatorOrgId = (int) ($creator->current_organization_id ?? 0);
        abort_unless(
            $creator->hasRole('Super Admin') || $creator->belongsToOrganization($creatorOrgId),
            403,
            'Necesitas un establecimiento para crear usuarios.'
        );

        $request->merge(['_allowed_role_names' => $allowedRoleNames]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'role' => ['required', 'exists:roles,name', Rule::in($allowedRoleNames)],
            'assigned_doctor_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ]);

        $created = $action->execute($validated, $creator);

        AdminActionAuditLogger::log($creator, 'admin.create_user', $created, $request, [
            'role' => $validated['role'],
            'assigned_doctor_user_id' => $validated['assigned_doctor_user_id'] ?? null,
        ]);

        return back()->with('success', 'Usuario creado exitosamente.');
    }

    public function toggleStatus(Request $request, User $user)
    {
        $this->authorizeManageUser(auth()->user(), $user);

        if ($user->id === auth()->id()) {
            return back()->with('error', 'No puedes desactivar tu propia cuenta.');
        }

        $user->forceFill(['is_active' => ! $user->is_active])->save();

        AdminActionAuditLogger::log($request->user(), 'admin.toggle_status', $user, $request, [
            'is_active' => (bool) $user->is_active,
        ]);

        return back()->with('success', 'Estado del usuario actualizado correctamente.');
    }

    public function updateRole(Request $request, User $user)
    {
        $actor = $request->user();
        $this->authorizeManageUser($actor, $user);

        $allowedRoleNames = $this->allowedRoleNamesFor($actor);
        abort_if(empty($allowedRoleNames), 403, 'No tienes permisos para gestionar roles.');

        $request->validate([
            'role' => ['required', 'exists:roles,name', Rule::in($allowedRoleNames)],
        ]);

        if ($user->id === auth()->id() && $user->hasRole('Super Admin') && $request->role !== 'Super Admin') {
            return back()->with('error', 'No puedes quitarte el rol de Super Admin a ti mismo.');
        }

        $previousRoles = $user->getRoleNames()->values()->all();
        $user->syncRoles([$request->role]);

        AdminActionAuditLogger::log($actor, 'admin.update_role', $user, $request, [
            'from' => $previousRoles,
            'to' => $request->role,
        ]);

        return back()->with('success', 'Rol actualizado correctamente.');
    }

    private function allowedRoleNamesFor(?User $actor): array
    {
        if (! $actor) {
            return [];
        }

        if ($actor->hasRole('Super Admin')) {
            return Role::query()->pluck('name')->all();
        }

        if ($actor->hasAnyRole(['Administrador', 'admin'])) {
            return Role::query()->where('name', '!=', 'Super Admin')->pluck('name')->all();
        }

        if ($this->isMedico($actor)) {
            return self::TEAM_ROLES;
        }

        return [];
    }

    private function authorizeManageUser(?User $actor, User $target): void
    {
        if (! $actor) {
            abort(403);
        }

        if ($actor->hasRole('Super Admin')) {
            return;
        }

        // El Administrador gestiona solo a los usuarios de su(s) propio(s) establecimiento(s), y nunca a un Super Admin. Antes salía aquí sin mirar nada y desactivaba o cambiaba el rol
        // de cualquier cuenta de cualquier establecimiento. 404 para no confirmar que la cuenta existe.
        if ($actor->hasAnyRole(['Administrador', 'admin'])) {
            abort_unless(
                ! $target->hasRole('Super Admin') && $this->sharesOrganization($actor, $target),
                404
            );

            return;
        }

        if ($this->isMedico($actor)) {
            $canManage = (int) $target->id === (int) $actor->id
                || (int) ($target->assigned_doctor_user_id ?? 0) === (int) $actor->id;

            abort_unless($canManage, 403, 'No autorizado para gestionar este usuario.');

            return;
        }

        abort_unless((int) $target->id === (int) $actor->id, 403, 'No autorizado para gestionar este usuario.');
    }

    /** ¿El usuario es miembro (o tiene como actual) alguno de los establecimientos a los que pertenece el actor? */
    private function sharesOrganization(User $actor, User $target): bool
    {
        $actorOrgIds = $actor->organizations()->pluck('organizations.id')->map(fn ($id) => (int) $id)->all();
        if ($actorOrgIds === []) {
            return false;
        }

        return in_array((int) $target->current_organization_id, $actorOrgIds, true)
            || $target->organizations()->whereIn('organizations.id', $actorOrgIds)->exists();
    }

    private function isMedico(?User $user): bool
    {
        return (bool) $user?->hasAnyRole(self::MEDICO_ROLES);
    }

    public function details(Request $request, User $user, UserActivityMetricsService $metricsService)
    {
        $this->authorizeSuperAdmin($request);

        $user->load([
            'roles',
            'subscriptions',
            'assignedDoctor:id,name,email',
            'customization',
            'doctor',
            'organizations',
            'currentOrganization',
            'aiWallet',
        ]);

        $loginLogs = UserLoginLog::query()
            ->where('user_id', $user->id)
            ->orderByDesc('occurred_at')
            ->limit(20)
            ->get(['id', 'status', 'ip_address', 'user_agent', 'device_type', 'session_duration_seconds', 'occurred_at']);

        $teamPrincipals = \DB::table('doctor_team_members')
            ->join('users', 'users.id', '=', 'doctor_team_members.principal_user_id')
            ->where('doctor_team_members.member_user_id', $user->id)
            ->where('doctor_team_members.status', 'active')
            ->select('users.id', 'users.name', 'users.email')
            ->get();

        $teamMembers = \DB::table('doctor_team_members')
            ->join('users', 'users.id', '=', 'doctor_team_members.member_user_id')
            ->where('doctor_team_members.principal_user_id', $user->id)
            ->where('doctor_team_members.status', 'active')
            ->select('users.id', 'users.name', 'users.email', 'doctor_team_members.created_at as joined_at')
            ->get();

        $patientCounts = [
            'owned' => \DB::table('doctor_patient')
                ->where('user_id', $user->id)
                ->where('role', 'owner')
                ->count(),
            'guest' => \DB::table('doctor_patient')
                ->where('user_id', $user->id)
                ->where('role', 'guest')
                ->count(),
            'created' => \DB::table('patients')
                ->where('created_by_user_id', $user->id)
                ->whereNull('deleted_at')
                ->count(),
        ];

        $aiRecentLogs = \DB::table('ai_usage_logs')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'feature', 'input_tokens', 'output_tokens', 'credits_input', 'credits_output', 'is_error', 'created_at']);

        $aiRecentTransactions = $user->aiWallet
            ? \DB::table('ai_wallet_transactions')
                ->where('ai_wallet_id', $user->aiWallet->id)
                ->whereIn('type', ['recharge', 'adjustment', 'bonus', 'refund'])
                ->orderByDesc('id')
                ->limit(10)
                ->get(['id', 'type', 'amount', 'balance_after', 'description', 'created_at'])
            : collect();

        $subscription = $user->subscriptions->first();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'professional_title' => $user->professional_title,
                'first_name' => $user->first_name,
                'last_name_paternal' => $user->last_name_paternal,
                'last_name_maternal' => $user->last_name_maternal,
                'mobile_phone' => $user->mobile_phone,
                'consultory_phone' => $user->consultory_phone,
                'consultory_address' => $user->consultory_address,
                'is_active' => (bool) $user->is_active,
                'google_id' => $user->google_id,
                'created_at' => $user->created_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'preferred_language' => $user->preferred_language,
                'preferred_region' => $user->preferred_region,
                'rfc' => $user->rfc,
                'professional_license' => $user->professional_license,
                'specialty' => $user->specialty,
                'institution' => $user->institution,
                'roles' => $user->roles->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values(),
            ],
            'doctor' => $user->doctor ? [
                'id' => $user->doctor->id,
                'first_name' => $user->doctor->first_name,
                'paternal_last_name' => $user->doctor->paternal_last_name,
                'maternal_last_name' => $user->doctor->maternal_last_name,
                'professional_license' => $user->doctor->professional_license,
                'specialty' => $user->doctor->specialty,
                'institution' => $user->doctor->institution,
                'phone' => $user->doctor->phone,
                'email' => $user->doctor->email,
            ] : null,
            'assigned_doctor' => $user->assignedDoctor ? [
                'id' => $user->assignedDoctor->id,
                'name' => $user->assignedDoctor->name,
                'email' => $user->assignedDoctor->email,
            ] : null,
            'customization' => $user->customization ? [
                'hidden_modules' => $user->customization->hidden_modules ?? [],
                'ux_overrides' => $user->customization->ux_overrides ?? [],
            ] : null,
            'organizations' => $user->organizations->map(fn ($o) => [
                'id' => $o->id,
                'name' => $o->name,
                'is_current' => $o->id === $user->current_organization_id,
            ])->values(),
            'team_principals' => $teamPrincipals,
            'team_members' => $teamMembers,
            'patient_counts' => $patientCounts,
            'activity_metrics' => $metricsService->forUser($user),
            'login_logs' => $loginLogs,
            'subscription' => $subscription ? [
                'id' => $subscription->id,
                'type' => $subscription->type ?? $subscription->name ?? null,
                'stripe_status' => $subscription->stripe_status,
                'stripe_price' => $subscription->stripe_price,
                'quantity' => $subscription->quantity,
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                'ends_at' => $subscription->ends_at?->toIso8601String(),
                'created_at' => $subscription->created_at?->toIso8601String(),
            ] : null,
            'ai_wallet' => $user->aiWallet ? [
                'balance' => (float) $user->aiWallet->balance,
                'grace_limit' => (float) $user->aiWallet->grace_limit,
            ] : null,
            'ai_recent_logs' => $aiRecentLogs,
            'ai_recent_transactions' => $aiRecentTransactions,
        ]);
    }

    public function impersonate(Request $request, User $user)
    {
        $this->authorizeSuperAdmin($request);

        if ((int) $user->id === (int) $request->user()->id) {
            return back()->with('error', 'No puedes impersonarte a ti mismo.');
        }

        if ($user->hasRole('Super Admin')) {
            return back()->with('error', 'No puedes impersonar a otro Super Admin.');
        }

        // Actor capturado ANTES de Auth::login: después, $request->user() sería el objetivo.
        $admin = $request->user();
        session()->put('impersonator_id', $admin->id);
        Auth::login($user);

        AdminActionAuditLogger::log($admin, 'admin.impersonate', $user, $request, [
            'target_name' => $user->name,
        ]);

        return redirect('/v2/dashboard')->with('success', "Ahora estás como {$user->name}");
    }

    public function stopImpersonating(Request $request)
    {
        $originalId = session()->pull('impersonator_id');
        abort_unless($originalId, 403, 'No hay sesión de impersonación activa.');

        $impersonated = $request->user(); // usuario que se estaba impersonando (auth actual)
        $admin = User::findOrFail($originalId);
        Auth::login($admin);

        AdminActionAuditLogger::log($admin, 'admin.stop_impersonating', $impersonated, $request, [
            'target_name' => $impersonated?->name,
        ]);

        return redirect('/v2/admin/users')->with('success', 'Sesión de impersonación finalizada.');
    }

    public function resetPassword(Request $request, User $user)
    {
        $this->authorizeSuperAdmin($request);

        if ((int) $user->id === (int) $request->user()->id) {
            return response()->json(['error' => 'No puedes resetear tu propia contraseña desde aquí.'], 422);
        }

        $newPassword = $this->generateTemporaryPassword();
        $user->forceFill(['password' => Hash::make($newPassword)])->save();

        // Bitácora inmutable — se registra el hecho, NUNCA la contraseña generada.
        AdminActionAuditLogger::log($request->user(), 'admin.reset_password', $user, $request, [
            'target_name' => $user->name,
        ]);

        return response()->json([
            'temporary_password' => $newPassword,
            'message' => 'Contraseña temporal generada. Compártela de forma segura — no se guardará en claro.',
        ]);
    }

    public function forceLogout(Request $request, User $user)
    {
        $this->authorizeSuperAdmin($request);

        if ((int) $user->id === (int) $request->user()->id) {
            return response()->json(['error' => 'No puedes cerrar tus propias sesiones desde aquí.'], 422);
        }

        try {
            $killed = app(RedisSessionRevoker::class)->revokeFor((int) $user->id);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'No se pudieron cerrar las sesiones: '.$e->getMessage(),
            ], 500);
        }

        $user->forceFill(['remember_token' => Str::random(60)])->save();

        AdminActionAuditLogger::log($request->user(), 'admin.force_logout', $user, $request, [
            'sessions_killed' => $killed,
        ]);

        return response()->json([
            'killed' => $killed,
            'message' => $killed > 0
                ? "Se cerraron {$killed} sesión(es) activa(s)."
                : 'No se encontraron sesiones activas para este usuario.',
        ]);
    }

    public function adjustCredits(Request $request, User $user, AiCreditService $creditService)
    {
        $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'not_in:0', 'min:-100000', 'max:100000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $admin = $request->user();
        $description = sprintf(
            'Ajuste admin (%s): %s',
            $admin->name,
            $validated['reason']
        );

        $transaction = $creditService->adjust(
            $user,
            (float) $validated['amount'],
            $description
        );

        AdminActionAuditLogger::log($admin, 'admin.adjust_credits', $user, $request, [
            'amount' => (float) $validated['amount'],
            'transaction_id' => $transaction->id,
        ]);

        $wallet = $user->aiWallet()->first();

        return response()->json([
            'message' => $validated['amount'] > 0
                ? "Se agregaron {$validated['amount']} créditos."
                : 'Se restaron '.abs($validated['amount']).' créditos.',
            'new_balance' => (float) $wallet->balance,
            'transaction' => [
                'id' => $transaction->id,
                'type' => $transaction->type,
                'amount' => (float) $transaction->amount,
                'balance_after' => (float) $transaction->balance_after,
                'description' => $transaction->description,
            ],
        ]);
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless(
            $request->user() && $request->user()->hasRole('Super Admin'),
            403,
            'Solo Super Admin puede usar esta acción.'
        );
    }

    private function generateTemporaryPassword(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ';
        $digits = '23456789';
        $symbols = '!@#$%&*';

        return collect([
            Str::substr(str_shuffle($alphabet), 0, 4),
            Str::substr(str_shuffle($digits), 0, 4),
            Str::substr(str_shuffle($symbols), 0, 2),
        ])->reduce(fn ($carry, $part) => str_shuffle($carry.$part), '');
    }
}
