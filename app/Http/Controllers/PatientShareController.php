<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Domain\Identity\Actions\CreatePatientShareAction;
use App\Domain\Identity\DTOs\PatientShareDTO;
use App\Http\Requests\StorePatientShareRequest;
use App\Models\Patient;
use App\Models\PatientShare;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class PatientShareController extends Controller
{
    /**
     * Display shares for a patient (portal view).
     */
    public function index(Patient $patient)
    {
        $user = Auth::user();

        // Verificar que el usuario es el paciente o tiene permiso
        if (! $this->canManagePatientShares($user, $patient)) {
            abort(403, 'No tienes permiso para gestionar esta información.');
        }

        // Al navegador del paciente solo viaja lo que la página usa: nunca el modelo Patient completo (trae
        // medical_notes y demás campos internos del médico) ni el User completo del médico invitado.
        $shares = PatientShare::with(['doctor:id,name,email'])
            ->byPatient($patient->id)
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->through(fn (PatientShare $share) => array_merge($share->withoutRelations()->toArray(), [
                'doctor' => $share->doctor?->only(['id', 'name', 'email']),
            ]));

        $stats = [
            'total' => PatientShare::byPatient($patient->id)->count(),
            'active' => PatientShare::byPatient($patient->id)->active()->count(),
            'pending' => PatientShare::byPatient($patient->id)->pending()->count(),
            'revoked' => PatientShare::byPatient($patient->id)->where('status', 'revoked')->count(),
        ];

        return Inertia::render('Portal/Shares/Index', [
            'patient' => [
                'id' => $patient->id,
                'public_id' => $patient->public_id,
                'full_name' => $patient->full_name,
            ],
            'shares' => $shares,
            'stats' => $stats,
            'categories' => PatientShare::CATEGORY_LABELS,
        ]);
    }

    /**
     * Create a new share.
     */
    public function store(StorePatientShareRequest $request, Patient $patient)
    {
        $dto = PatientShareDTO::fromRequest($request, $patient->id);
        $share = app(CreatePatientShareAction::class)->execute($dto);

        return back()->with('success', 'Información compartida exitosamente.')
            ->with('share', [
                'id' => $share->id,
                'token' => $share->share_token,
                'share_url' => $share->getShareUrl(),
                'whatsapp_url' => $share->getWhatsAppUrl(),
                'doctor_exists' => (bool) $share->doctor_id,
            ]);
    }

    /**
     * Revoke a share.
     */
    public function revoke(PatientShare $share)
    {
        $user = Auth::user();

        // Verificar permiso
        $patient = $share->patient;
        if (! $this->canManagePatientShares($user, $patient)) {
            abort(403, 'No tienes permiso para revocar este acceso.');
        }

        if ($share->isRevoked()) {
            return back()->with('error', 'Este acceso ya fue revocado.');
        }

        $share->revoke();

        return back()->with('success', 'Acceso revocado exitosamente.');
    }

    /**
     * Access shared patient information (for doctors).
     * This is the public endpoint doctors use to access patient info.
     */
    public function access(string $token)
    {
        $share = PatientShare::where('share_token', $token)->first();

        if (! $share) {
            return Inertia::render('PatientShare/Invalid', [
                'message' => 'El enlace de acceso no es válido.',
            ]);
        }

        if ($share->isExpired()) {
            $share->markAsExpired();

            return Inertia::render('PatientShare/Invalid', [
                'message' => 'Este enlace de acceso ha expirado.',
            ]);
        }

        if ($share->isRevoked()) {
            return Inertia::render('PatientShare/Invalid', [
                'message' => 'Este acceso ha sido revocado por el paciente.',
            ]);
        }

        $user = Auth::user();

        // Si es una invitación pendiente y el usuario está autenticado como médico: solo la acepta el invitado
        if ($share->isPending() && $user && $user->hasRole('Médico')) {
            if (! $share->invitedEmailMatches($user->email)) {
                return Inertia::render('PatientShare/Invalid', [
                    'message' => 'Esta invitación fue enviada a otro correo electrónico.',
                ]);
            }
            $share->accept($user->id);
            PatientAccessLogger::log($share->patient_id, 'share_accepted', request());
        }

        // Si el usuario está autenticado y es el médico autorizado, mostrar la información
        if ($user && $share->isActive() && $share->doctor_id === $user->id) {
            return $this->showSharedInfo($share);
        }

        // Si hay doctor asignado pero el usuario actual no coincide
        if ($share->doctor_id && (! $user || $share->doctor_id !== $user->id)) {
            if (! $user) {
                // Redirigir al login
                return redirect()->route('login')
                    ->with('info', 'Por favor, inicia sesión para acceder a esta información.');
            }

            return Inertia::render('PatientShare/Invalid', [
                'message' => 'No tienes permiso para acceder a esta información.',
            ]);
        }

        // Si es una invitación pendiente y el usuario no está autenticado
        if ($share->isPending() && ! $user) {
            return Inertia::render('PatientShare/Register', [
                // Visitante sin sesión: solo el correo invitado para prellenar el registro, nunca el expediente.
                'share' => ['doctor_email' => $share->doctor_email],
                'token' => $token,
                'categories' => $share->getSharedCategoriesLabels(),
                'patient_name' => $share->patient->first_name.' '.$share->patient->paternal_last_name,
            ]);
        }

        // Si el usuario está autenticado pero no es médico, mostrar mensaje
        if ($user && ! $user->hasRole('Médico')) {
            return Inertia::render('PatientShare/Invalid', [
                'message' => 'Solo los médicos pueden acceder a esta información compartida.',
            ]);
        }

        // Si es pendiente y hay usuario médico, aceptar y mostrar (solo el invitado)
        if ($share->isPending() && $user) {
            if (! $share->invitedEmailMatches($user->email)) {
                return Inertia::render('PatientShare/Invalid', [
                    'message' => 'Esta invitación fue enviada a otro correo electrónico.',
                ]);
            }
            $share->accept($user->id);
            PatientAccessLogger::log($share->patient_id, 'share_accepted', request());

            return $this->showSharedInfo($share);
        }

        return Inertia::render('PatientShare/Invalid', [
            'message' => 'No se pudo procesar la solicitud.',
        ]);
    }

    /**
     * Process registration for a doctor accessing shared info.
     */
    public function processRegistration(Request $request, string $token)
    {
        $share = PatientShare::where('share_token', $token)->first();

        if (! $share || ! $share->isPending() || $share->isExpired()) {
            return back()->with('error', 'El enlace no es válido o ha expirado.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'professional_license' => 'required|string|max:50',
            'specialty' => 'nullable|string|max:100',
        ]);

        // Si el paciente invitó a un correo, la cuenta nueva tiene que ser de ese correo (P1-1)
        if (! $share->invitedEmailMatches($validated['email'])) {
            return back()->withErrors(['email' => 'Usa el correo al que el paciente envió la invitación.']);
        }

        // Crear el usuario médico
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'professional_license' => $validated['professional_license'],
            'specialty' => $validated['specialty'] ?? null,
            'email_verified_at' => now(),
            'is_active' => true,
            'is_onboarding_complete' => false,
        ]);

        // Asignar rol de médico
        $user->assignRole('Médico');

        // Aceptar el share
        $share->accept($user->id);

        // Autenticar al usuario
        Auth::login($user);
        PatientAccessLogger::log($share->patient_id, 'share_accepted', $request);

        // Redirigir a la vista de información compartida
        return redirect()->route('patient-share.access', ['token' => $token])
            ->with('success', '¡Bienvenido a Exclie! Ahora puedes ver la información del paciente.');
    }

    /**
     * Show the shared information to the authorized doctor.
     */
    private function showSharedInfo(PatientShare $share)
    {
        $scope = \App\Models\Scopes\DoctorPatientScope::class;
        $patient = Patient::withoutGlobalScope($scope)->findOrFail($share->patient_id);
        // Bitácora: cada vista de lo compartido queda en patient_record_views (el paciente la ve en su portal)
        PatientAccessLogger::log($patient, 'view_shared_info', request());
        $data = [
            // Solo los datos del acceso; el paciente va aparte y acotado (lo demás depende de las categorías).
            'share' => $share->withoutRelations()->only(['id', 'status', 'shared_categories', 'accepted_at', 'expires_at']),
            'patient' => [
                'id' => $patient->id,
                'name' => $patient->first_name.' '.$patient->paternal_last_name.' '.($patient->maternal_last_name ?? ''),
                'birth_date' => $patient->birth_date,
                'sex' => $patient->sex,
                'blood_type' => $patient->blood_type,
            ],
            'categories' => $share->shared_categories,
        ];

        // Cargar información según las categorías compartidas
        if ($share->sharesDiagnoses()) {
            $data['diagnoses'] = $patient->consultations()->withoutGlobalScope($scope)
                ->with(['diagnoses' => fn ($q) => $q->withoutGlobalScope($scope)])
                ->select('id', 'consulted_at')
                ->orderBy('consulted_at', 'desc')
                ->get()
                ->map(function ($consultation) {
                    return [
                        'date' => $consultation->consulted_at,
                        'diagnoses' => $consultation->diagnoses,
                    ];
                });
        }

        if ($share->sharesStudies()) {
            $data['studies'] = $patient->clinicalResults()->withoutGlobalScope($scope)
                ->orderBy('created_at', 'desc')
                ->get();
        }

        if ($share->sharesPrescriptions()) {
            $data['prescriptions'] = $patient->consultations()->withoutGlobalScope($scope)
                ->with('prescriptions')
                ->whereHas('prescriptions')
                ->orderBy('consulted_at', 'desc')
                ->get()
                ->pluck('prescriptions')
                ->flatten();
        }

        if ($share->sharesAntecedents()) {
            $data['antecedents'] = [
                'personal' => $patient->personalAntecedents ?? [],
                'family' => $patient->familyAntecedents ?? [],
                'allergies' => $patient->allergies()->withoutGlobalScope($scope)->get(),
            ];
        }

        if ($share->sharesStudyLinks()) {
            $data['study_links'] = $patient->files()
                ->where('type', 'study_link')
                ->orderBy('created_at', 'desc')
                ->get();
        }

        if ($share->sharesOrders()) {
            $data['orders'] = $patient->consultations()->withoutGlobalScope($scope)
                ->with('studyOrders')
                ->whereHas('studyOrders')
                ->orderBy('consulted_at', 'desc')
                ->get()
                ->pluck('studyOrders')
                ->flatten();
        }

        return Inertia::render('PatientShare/View', $data);
    }

    /**
     * Get shares for a doctor (their received shares).
     */
    public function doctorShares()
    {
        $user = Auth::user();

        if (! $user->hasRole(['Médico', 'Super Admin', 'Administrador'])) {
            abort(403, 'No tienes permiso para ver esta información.');
        }

        // El médico invitado solo recibe la identificación mínima del paciente; el contenido clínico se rige por
        // las categorías compartidas (showSharedInfo), no por el modelo Patient completo.
        $forDoctor = fn (PatientShare $share) => array_merge($share->withoutRelations()->toArray(), [
            'patient' => $share->patient?->only(['id', 'first_name', 'paternal_last_name', 'email']),
        ]);

        $shares = PatientShare::with(['patient'])
            ->toDoctor($user->id)
            ->active()
            ->orderBy('accepted_at', 'desc')
            ->paginate(10)
            ->through($forDoctor);

        // También incluir invitaciones pendientes por email
        $pendingInvitations = PatientShare::with(['patient'])
            ->toDoctorEmail($user->email)
            ->pending()
            ->get()
            ->map($forDoctor)
            ->values();

        return Inertia::render('PatientShare/DoctorIndex', [
            'shares' => $shares,
            'pendingInvitations' => $pendingInvitations,
        ]);
    }

    /**
     * Accept a pending invitation.
     */
    public function acceptInvitation(PatientShare $share)
    {
        $user = Auth::user();

        if (! $user->hasRole('Médico')) {
            abort(403, 'Solo los médicos pueden aceptar invitaciones.');
        }

        if (! $share->isPending()) {
            return back()->with('error', 'Esta invitación ya no está disponible.');
        }

        // Aceptar por id solo vale para invitaciones dirigidas al correo del médico (las que le lista doctorShares). Una
        // invitación sin correo (enviada por teléfono) solo se acepta con su enlace, porque el token es el secreto: por id
        // cualquier médico podía tomarla y quedarse con el acceso (revisión de seguridad 2026-11-23).
        if (blank($share->doctor_email) || ! $share->invitedEmailMatches($user->email)) {
            abort(403, 'Esta invitación fue enviada a otro correo electrónico.');
        }

        $share->accept($user->id);
        PatientAccessLogger::log($share->patient_id, 'share_accepted', request());

        return back()->with('success', 'Invitación aceptada. Ahora puedes ver la información del paciente.');
    }

    /**
     * Check if user can manage patient shares.
     */
    private function canManagePatientShares(User $user, Patient $patient): bool
    {
        // Super Admin gestiona todo; el Administrador, los de su establecimiento (H10, 2026-11-28: DoctorPatientScope lo
        // deja pasar sin filtro de organización).
        if ($user->hasRole('Super Admin')) {
            return true;
        }
        if ($user->hasRole('Administrador') && (int) $patient->organization_id === (int) $user->current_organization_id) {
            return true;
        }

        // Si el usuario tiene rol de Paciente, verificar que sea su propio expediente
        if ($user->hasRole('Paciente')) {
            // TODO: Implementar relación user->patient
            // Por ahora, verificar por email
            return (int) $patient->user_id === (int) $user->id
                || (filled($patient->email) && mb_strtolower($patient->email) === mb_strtolower((string) $user->email));
        }

        // Los médicos owners pueden gestionar shares (sea o no el creador original)
        if ($user->hasRole('Médico')) {
            return $patient->isOwnedBy($user) || (int) $patient->created_by_user_id === (int) $user->id;
        }

        return false;
    }
}
