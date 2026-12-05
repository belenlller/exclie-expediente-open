<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Services\DashboardGreeting;
use App\Domain\Clinical\Services\DashboardIndicatorsService;
use App\Domain\Clinical\Services\DashboardPeriodResolver;
use App\Domain\Clinical\Services\DashboardRecentConsultationsService;
use App\Domain\Scheduling\Services\DashboardAgendaService;
use App\Http\Requests\ShowDashboardRequest;
use App\Models\Patient;
use App\Models\User;
use App\Models\UserPinnedPatient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardIndicatorsService $indicators,
        private readonly DashboardAgendaService $agenda,
        private readonly DashboardPeriodResolver $periods,
        private readonly DashboardGreeting $greeting,
        private readonly DashboardRecentConsultationsService $recent,
    ) {}

    /**
     * Tablero de inicio: agenda del día arriba y, debajo, los indicadores del médico (o del establecimiento para
     * administración sin perfil de médico). Acordado con el responsable del producto el 28-nov-2026.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Redirigir pacientes a su portal
        if ($user->hasRole('Paciente')) {
            // Paciente que se registró solo y aún no tiene expediente: su
            // primer paso es el cuestionario de entrada (crea el expediente).
            if ($user->needsSelfIntakeRecord()) {
                return redirect()->route('v2.portal.intake');
            }

            return redirect()->route('portal.index');
        }

        // Periodo y alcance llegan por URL (?periodo=…&alcance=…); los valida y autoriza su FormRequest (403 si se pide
        // un alcance ajeno). Se resuelve aquí y no en la firma porque la ruta V2 (routes/web.php, cambio de componente)
        // llama a index() con el Request base.
        $params = app(ShowDashboardRequest::class)->validated();

        $orgId = (int) ($user->current_organization_id ?? 0);
        $now = orgNow()->toImmutable();

        // Cada bloque va en closure: en la recarga parcial del selector de periodo o de alcance (only: ['indicators'])
        // Inertia solo evalúa los indicadores y no vuelve a consultar agenda, resultados ni seguimientos.
        return Inertia::render('Dashboard', [
            'indicators' => fn () => $this->indicators->forUser($user, $now, $params['periodo'] ?? null, $params['alcance'] ?? null),
            'todayAppointments' => fn () => $this->agenda->forToday($user, $now),
            'resultsRecent' => fn () => $this->indicators->recentResults($user),
            'pinnedPatients' => fn () => $this->pinnedPatientsList($user, $orgId),
            // Perezosa: no se calcula al cargar; el bloque plegado la pide al abrirse (Inertia::lazy existe en todas las
            // versiones de inertia-laravel; optional() solo desde la 2).
            'latestConsultations' => Inertia::lazy(fn () => $this->recent->forUser($user)),
            'today' => [
                'date' => $now->toDateString(),
                'label' => $this->periods->dayLabel($now),
                'hour' => (int) $now->format('G'),
                'timezone' => $now->getTimezone()->getName(),
                'greeting_name' => $this->greeting->name(
                    $user->name,
                    $user->professional_title,
                    $this->indicators->isDoctor($user, $orgId),
                ),
            ],
            'quickAccess' => $request->boolean('quick_access', false),
        ]);
    }

    /**
     * Pacientes en seguimiento del usuario (los fijados), para el panel lateral del tablero. El número de la tarjeta
     * «Por atender» es el largo de esta lista: no hace falta contar aparte.
     *
     * @return list<array{id: int, patient_id: int, name: string, status: ?string, reason: string}>
     */
    private function pinnedPatientsList(User $user, int $orgId): array
    {
        return $this->buildPinnedPatientsQuery($user, $orgId)
            ->with('patient:id,first_name,paternal_last_name,maternal_last_name')
            ->orderBy('sort_order')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (UserPinnedPatient $pinned) => [
                'id' => (int) $pinned->id,
                'patient_id' => (int) $pinned->patient_id,
                'name' => $pinned->patient
                    ? trim($pinned->patient->first_name.' '.$pinned->patient->paternal_last_name)
                    : 'N/A',
                'status' => $pinned->status,
                'reason' => $pinned->reason ?? 'Sin notas',
            ])
            ->values()
            ->all();
    }

    /**
     * Query base de pacientes fijados por el usuario, con scope de visibilidad
     * clínica y de organización. Reusada por el dashboard y por el acceso rápido
     * global (icono de pin en la barra superior, disponible en todas las páginas).
     */
    private function buildPinnedPatientsQuery(User $user, int $orgId): Builder
    {
        return UserPinnedPatient::query()
            ->where('user_pinned_patients.user_id', $user->id)
            ->whereHas('patient', function (Builder $patientQuery) use ($orgId, $user) {
                $patientQuery->where('organization_id', $orgId);
                $this->applyPatientVisibilityScope($patientQuery, $user);
            });
    }

    /**
     * Acceso rápido global a pacientes fijados: devuelve en JSON la lista del
     * usuario actual para el menú del icono de pin en la barra superior
     * (LayoutV2). Ligero y bajo demanda (se llama al abrir el menú), sin
     * recargar la página ni engordar cada respuesta de Inertia.
     */
    public function pinnedPatientsJson(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $orgId = (int) ($user->current_organization_id ?? 0);

        // Colores Vuetify por estado (el dashboard usa clases Tailwind; aquí,
        // en el layout MD3, mapeamos a tokens de color nativos de Vuetify).
        // Tolerante a las dos grafías que existen en datos históricos
        // (con y sin acento) para que el chip pinte el color correcto.
        $chipColors = [
            'Critico' => 'error',
            'Crítico' => 'error',
            'Observación' => 'warning',
            'Observacion' => 'warning',
            'Estable' => 'success',
            'Nuevo' => 'info',
        ];

        $patients = $this->buildPinnedPatientsQuery($user, $orgId)
            ->with('patient:id,first_name,paternal_last_name,maternal_last_name,public_id')
            ->orderBy('sort_order')
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($pinned) use ($chipColors) {
                return [
                    'id' => $pinned->id,
                    'patient_id' => $pinned->patient_id,
                    'name' => $pinned->patient
                        ? trim($pinned->patient->first_name.' '.$pinned->patient->paternal_last_name)
                        : 'N/A',
                    'status' => $pinned->status,
                    'color' => $chipColors[$pinned->status] ?? 'info',
                    'reason' => $pinned->reason ?: 'Sin notas',
                ];
            })
            ->values();

        return response()->json([
            'count' => $patients->count(),
            'patients' => $patients,
        ]);
    }

    /**
     * Pin a patient to the user's dashboard
     */
    public function pinPatient(Request $request, Patient $patient)
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless((int) $patient->organization_id === (int) ($user->current_organization_id ?? 0), 403);
        abort_unless($this->userCanAccessPatient($user, $patient), 403);

        // Check if already pinned
        $exists = UserPinnedPatient::where('user_id', $user->id)
            ->where('patient_id', $patient->id)
            ->exists();

        if ($exists) {
            return back()->with('error', 'El paciente ya está fijado');
        }

        UserPinnedPatient::create([
            'user_id' => $user->id,
            'patient_id' => $patient->id,
            'status' => $request->input('status', 'Nuevo'),
            'reason' => $request->input('reason', 'Seguimiento iniciado'),
        ]);

        return back()->with('success', 'Paciente fijado correctamente');
    }

    /**
     * Unpin a patient from the user's dashboard
     */
    public function unpinPatient(Request $request, UserPinnedPatient $pinnedPatient)
    {
        /** @var User $user */
        $user = $request->user();

        // Ensure the user owns this pinned patient
        if ($pinnedPatient->user_id !== $user->id) {
            abort(403);
        }

        $pinnedPatient->delete();

        return back()->with('success', 'Paciente eliminado de seguimiento');
    }

    /**
     * Update pinned patient status
     */
    public function updatePinnedPatient(Request $request, UserPinnedPatient $pinnedPatient)
    {
        /** @var User $user */
        $user = $request->user();

        if ($pinnedPatient->user_id !== $user->id) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => 'nullable|string|in:Critico,Estable,Observación,Nuevo',
            'reason' => 'nullable|string|max:500',
        ]);

        $pinnedPatient->update($validated);

        return back()->with('success', 'Paciente actualizado');
    }

    /**
     * Search patients for global search
     */
    public function searchPatients(Request $request)
    {
        $query = trim((string) $request->input('query', $request->input('q', '')));
        /** @var User $user */
        $user = $request->user();

        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $light = $request->boolean('light');
        $limit = (int) $request->input('limit', $light ? 20 : 10);
        $limit = max(1, min($limit, 50));
        $orgId = (int) ($user->current_organization_id ?? 0);

        // Meilisearch first; fallback to searchTokens (LIKE) si Meilisearch falla.
        try {
            // take amplio (x10): Meili solo puede filtrar por organization_id — la
            // visibilidad por médico se aplica DESPUÉS en la BD. En una org grande
            // (cientos de miles de pacientes), un top-60 global puede no contener NINGUNO de
            // los pacientes de este médico aunque tenga decenas que coinciden (incidente
            // reportado por un médico usuario el 2026-08-19: un nombre común con más de mil
            // coincidencias en la org y unas decenas suyas daba resultado vacío). Ver además
            // el complemento de abajo.
            $candidateIds = Patient::search($query)
                ->where('organization_id', $orgId)
                ->take($limit * 10)
                ->keys()
                ->all();

            $rawPatients = Patient::query()
                ->whereIn('id', $candidateIds)
                ->visibleTo($user)
                ->limit($limit)
                ->get();

            $rawPatients = $rawPatients->sortBy(fn ($p) => array_search($p->id, $candidateIds))->values();

            // El índice NO está garantizado al día (SCOUT_QUEUE=true): un paciente recién
            // capturado tarda segundos-minutos en aparecer en Meili, y para el médico eso
            // se lee como "no se guardó" (incidente de un médico usuario 2026-08-19: buscó al
            // paciente que acababa de crear y la búsqueda devolvió vacío). Complemento
            // barato: LIKE solo sobre los tocados en las últimas 24 h — son pocas filas,
            // así que corre en ms, y cubre exactamente la ventana del desfase. Van primero:
            // el que acabas de capturar es el que estás buscando.
            $recent = Patient::visibleTo($user)
                ->where('updated_at', '>', now()->subDay())
                ->searchTokens($query)
                ->whereNotIn('id', $rawPatients->pluck('id'))
                ->limit($limit)
                ->get();

            if ($recent->isNotEmpty()) {
                $rawPatients = $recent->concat($rawPatients)->unique('id')->take($limit)->values();
            }

            // Si aun así no se llenó el límite, completar con LIKE + visibleTo: cubre el
            // truncamiento del top-N de Meili (el caso del nombre común descrito arriba). Solo corre cuando el
            // resultado viene corto, que es exactamente cuando hace falta.
            if ($rawPatients->count() < $limit) {
                $extra = Patient::visibleTo($user)
                    ->searchTokens($query)
                    ->whereNotIn('patients.id', $rawPatients->pluck('id'))
                    ->limit($limit - $rawPatients->count())
                    ->get();
                $rawPatients = $rawPatients->concat($extra)->values();
            }
        } catch (\Throwable $e) {
            \Log::warning('Meilisearch search fallback to LIKE', ['error' => $e->getMessage()]);
            $rawPatients = Patient::visibleTo($user)
                ->searchTokens($query)
                ->limit($limit)
                ->get();
        }

        // Búsqueda por ID interno (el que muestra la URL / expediente): si la consulta es
        // solo dígitos, la coincidencia exacta va primero. Sigue pasando por visibleTo —
        // un ID ajeno no revela nada.
        if (ctype_digit($query)) {
            $byId = Patient::visibleTo($user)->whereKey((int) $query)->get();
            if ($byId->isNotEmpty()) {
                $rawPatients = $byId->concat($rawPatients)->unique('id')->take($limit)->values();
            }
        }

        $patients = $rawPatients->map(function ($patient) use ($light) {
            $fullName = trim(
                implode(' ', array_filter([
                    $patient->first_name,
                    $patient->paternal_last_name,
                    $patient->maternal_last_name,
                ]))
            );

            $base = [
                'id' => $patient->id,
                'name' => $fullName,
                'full_name' => $fullName,
                'first_name' => $patient->first_name,
                'paternal_last_name' => $patient->paternal_last_name,
                'maternal_last_name' => $patient->maternal_last_name,
                'public_id' => $patient->public_id,
                'curp' => $patient->curp,
                'mobile_phone' => $patient->mobile_phone,
                'birth_date' => $patient->birth_date?->format('Y-m-d'),
                'sex' => $patient->sex,
                'age' => $patient->age,
            ];

            if ($light) {
                return $base;
            }

            $firstConsultation = $patient->consultations()->oldest('consulted_at')->first();

            return $base + [
                'first_consultation_date' => $firstConsultation?->consulted_at?->timezone(orgTimezone())->format('d/m/Y'),
                'first_consultation_age' => $firstConsultation && $patient->birth_date
                    ? (int) $patient->birth_date->diffInYears($firstConsultation->consulted_at)
                    : null,
            ];
        });

        return response()->json($patients);
    }

    /**
     * Get patient by ID for API
     */
    public function getPatient(Request $request, Patient $patient)
    {
        /** @var User $user */
        $user = $request->user();

        // Verificar que el paciente pertenece a la organización del usuario y es visible para el usuario actual.
        if (
            (int) $patient->organization_id !== (int) ($user->current_organization_id ?? 0)
            || ! $this->userCanAccessPatient($user, $patient)
        ) {
            abort(403);
        }

        return response()->json([
            'id' => $patient->id,
            'first_name' => $patient->first_name,
            'paternal_last_name' => $patient->paternal_last_name,
            'maternal_last_name' => $patient->maternal_last_name,
            'public_id' => $patient->public_id,
        ]);
    }

    /**
     * Visibilidad de pacientes = EXACTAMENTE la de las páginas: Patient::scopeVisibleTo.
     *
     * Antes había una reimplementación local (creador + pivote directo) que NO conocía
     * doctor_team_members: a una asistente de equipo el dashboard le mostraba 175 pacientes
     * mientras la página de pacientes le mostraba 15,191 (medido en prod, 2026-08-19,
     * usuaria #626). Delegar al scope canónico elimina la clase entera de divergencias:
     * si mañana cambia la regla de visibilidad, el dashboard la hereda solo.
     */
    private function applyPatientVisibilityScope(Builder $query, User $user): void
    {
        $query->visibleTo($user);
    }

    private function userCanAccessPatient(User $user, Patient $patient): bool
    {
        return Patient::visibleTo($user)->whereKey($patient->getKey())->exists();
    }
}
