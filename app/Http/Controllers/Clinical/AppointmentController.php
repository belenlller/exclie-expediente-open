<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Scheduling\Actions\CancelAppointmentAction;
use App\Domain\Scheduling\Actions\CreateAppointmentAction;
use App\Domain\Scheduling\Actions\UpdateAppointmentAction;
use App\Domain\Scheduling\DTOs\AppointmentDTO;
use App\Domain\Scheduling\DTOs\CancelAppointmentDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Scheduling\CancelAppointmentRequest;
use App\Http\Requests\Scheduling\StoreAppointmentRequest;
use App\Http\Requests\Scheduling\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Doctor;
use App\Models\Message;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AppointmentController extends Controller
{
    use AuthorizesRequests;

    /**
     * Display the agenda page
     */
    public function index(Request $request)
    {
        $this->ensureDefaultAppointmentTypes($request->user()->id);

        // Selector de pacientes en agenda: ahora autocomplete async vía /api/patients/search
        // (Meilisearch). Anteriormente precargaba TODOS los pacientes de TODAS las orgs
        // con 3 subqueries correlacionadas — reventaba memoria con 200K pacientes.
        $patients = [];

        return Inertia::render('Clinical/AgendaManager', [
            'patients' => $patients,
            'officeHours' => $this->resolveOfficeHours($request->user()),
            'appointmentTypes' => AppointmentType::forUser($request->user()->id)
                ->ordered()
                ->get(),
            'doctors' => User::query()
                ->whereIn('id', Doctor::query()->select('user_id')->whereNotNull('user_id'))
                ->select('id', 'name', 'email')
                ->orderBy('name')
                ->get()
                ->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                ]),
        ]);
    }

    /**
     * Horario de consultorio que debe mostrar la agenda.
     *
     * Médico → el suyo. Asistente/recepción → la unión de los horarios de los
     * médicos a los que asiste (la hora más temprana y la más tardía), para que
     * no se le oculte ninguna cita de las agendas que administra.
     */
    private function resolveOfficeHours(User $user): array
    {
        $principalIds = \DB::table('doctor_team_members')
            ->where('member_user_id', $user->id)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->pluck('principal_user_id')
            ->all();

        $users = collect([$user]);

        if (! empty($principalIds)) {
            $users = $users->merge(User::query()->whereIn('id', $principalIds)->get());
        }

        $ranges = $users->map(fn (User $u) => $u->officeHoursRange());

        return [
            'start' => $ranges->min('start'),
            'end' => $ranges->max('end'),
        ];
    }

    /**
     * Restringe una query de citas a las agendas que el usuario puede ver
     * (lógica en Appointment::scopeVisibleInAgendaOf, compartida con recordatorios).
     */
    private function applyAgendaVisibility($query, User $user): void
    {
        $query->visibleInAgendaOf($user);
    }

    /**
     * Busca la(s) próxima(s) cita(s) de un paciente por nombre.
     *
     * Reportado por un médico usuario (2026-07-15): "a veces marcan pacientes para
     * investigar qué día les toca la cita [...] se podría poner algo donde se
     * escribe el nombre y el buscador va a la cita en fecha próxima, para no
     * tener que buscar día a día."
     *
     * Busca contra el nombre desnormalizado de la cita (`patient_name`, que es lo
     * que llenan las citas legacy y las de prospectos sin expediente) y contra el
     * expediente relacionado. Solo devuelve citas futuras, ordenadas por cercanía.
     */
    public function searchUpcoming(Request $request)
    {
        $validated = $request->validate([
            'q' => 'required|string|min:2|max:100',
        ]);

        $term = trim($validated['q']);
        $tz = orgTimezone();

        $query = Appointment::with(['patient', 'appointmentType'])
            ->where('start', '>=', now()->subHours(12))
            ->whereNotIn('status', [Appointment::STATUS_CANCELED])
            ->where(function ($q) use ($term) {
                $q->where('appointments.patient_name', 'like', '%'.$term.'%')
                    ->orWhere('appointments.title', 'like', '%'.$term.'%')
                    ->orWhereHas('patient', function ($p) use ($term) {
                        $p->where(function ($inner) use ($term) {
                            $inner->where('first_name', 'like', '%'.$term.'%')
                                ->orWhere('paternal_last_name', 'like', '%'.$term.'%')
                                ->orWhere('maternal_last_name', 'like', '%'.$term.'%')
                                ->orWhereRaw("CONCAT_WS(' ', first_name, paternal_last_name, maternal_last_name) LIKE ?", ['%'.$term.'%']);
                        });
                    });
            })
            ->orderBy('start');

        $this->applyAgendaVisibility($query, $request->user());

        $results = $query->limit(15)->get()->map(function (Appointment $appointment) use ($tz) {
            $localStart = $appointment->start->timezone($tz);

            return [
                'id' => $appointment->id,
                'patient_id' => $appointment->patient_id,
                'patient_name' => $appointment->patient_display_name,
                'type_name' => $appointment->appointmentType?->name,
                'status' => $appointment->status,
                'start' => $localStart->toIso8601String(),
                'date' => $localStart->format('Y-m-d'),
                'date_label' => $localStart->translatedFormat('D j M Y, g:i a'),
            ];
        });

        return response()->json($results);
    }

    /**
     * Get appointments for FullCalendar (JSON endpoint)
     */
    public function getEvents(Request $request)
    {
        $request->validate([
            'start' => 'required|date',
            'end' => 'required|date',
        ]);

        $user = $request->user();

        $query = Appointment::with(['patient', 'user', 'appointmentType'])
            ->dateRange($request->start, $request->end);

        $this->applyAgendaVisibility($query, $user);

        $appointments = $query->get()
            ->map(fn ($appointment) => $appointment->toFullCalendarEvent());

        return response()->json($appointments);
    }

    /**
     * Store a new appointment
     */
    public function store(StoreAppointmentRequest $request, CreateAppointmentAction $action)
    {
        $appointment = $action->execute(AppointmentDTO::fromRequest($request), $request->user()->id);

        return response()->json([
            'message' => 'Cita creada exitosamente',
            'appointment' => $appointment->toFullCalendarEvent(),
        ], 201);
    }

    /**
     * Display the specified appointment
     */
    public function show(Appointment $appointment)
    {
        $this->authorize('view', $appointment);

        $appointment->load(['patient', 'user']);

        return response()->json($appointment);
    }

    /**
     * Update the specified appointment
     */
    public function update(UpdateAppointmentRequest $request, Appointment $appointment, UpdateAppointmentAction $action)
    {
        $appointment = $action->execute(AppointmentDTO::fromRequest($request), $appointment);

        return response()->json([
            'message' => 'Cita actualizada exitosamente',
            'appointment' => $appointment->toFullCalendarEvent(),
        ]);
    }

    /**
     * Update appointment dates (for drag & drop)
     */
    public function updateDates(Request $request, Appointment $appointment)
    {
        $this->authorize('update', $appointment);

        $validated = $request->validate([
            'start' => 'required|date',
            'end' => 'required|date|after:start',
        ]);

        $validated['start'] = Carbon::parse($validated['start'])->utc()->format('Y-m-d H:i:s');
        $validated['end'] = Carbon::parse($validated['end'])->utc()->format('Y-m-d H:i:s');

        $appointment->update($validated);
        $appointment->load(['patient', 'user']);

        return response()->json([
            'message' => 'Cita reagendada exitosamente',
            'appointment' => $appointment->toFullCalendarEvent(),
        ]);
    }

    /**
     * Update appointment status
     */
    public function updateStatus(Request $request, Appointment $appointment)
    {
        if (! $this->canUpdateAppointmentStatus($request->user(), $appointment)) {
            abort(403, 'No autorizado para actualizar esta cita');
        }
        // Y la misma regla de establecimiento que ver, editar y borrar la cita.
        $this->authorize('updateStatus', $appointment);

        $validated = $request->validate([
            'status' => [
                'sometimes',
                'required',
                Rule::in([
                    Appointment::STATUS_SCHEDULED,
                    Appointment::STATUS_CONFIRMED,
                    Appointment::STATUS_WAITING,
                    Appointment::STATUS_IN_CONSULTATION,
                    Appointment::STATUS_FINISHED,
                    Appointment::STATUS_CANCELED,
                    Appointment::STATUS_NO_SHOW,
                ]),
            ],
            'is_in_office' => 'sometimes|required|boolean',
        ]);

        if (! array_key_exists('status', $validated) && ! array_key_exists('is_in_office', $validated)) {
            return response()->json([
                'message' => 'No se recibieron cambios para actualizar.',
            ], 422);
        }

        $wasInOffice = (bool) $appointment->is_in_office;
        $nowInOffice = $wasInOffice;
        if (array_key_exists('is_in_office', $validated)) {
            $nowInOffice = (bool) $validated['is_in_office'];
            $validated['arrived_at'] = $nowInOffice ? now() : null;
        }

        $appointment->update($validated);
        $appointment->load(['patient', 'user']);

        if (! $wasInOffice && $nowInOffice) {
            $this->notifyDoctorPatientArrived($appointment, $request->user());
        }

        return response()->json([
            'message' => array_key_exists('is_in_office', $validated)
                ? 'Estado de sala de espera actualizado exitosamente'
                : 'Estado actualizado exitosamente',
            'appointment' => $appointment->toFullCalendarEvent(),
        ]);
    }

    /**
     * Cancelar con motivo (conserva la cita; si tenía evento en Google Calendar lo elimina).
     */
    public function cancel(CancelAppointmentRequest $request, Appointment $appointment, CancelAppointmentAction $action)
    {
        $result = $action->execute($appointment, CancelAppointmentDTO::fromRequest($request));

        return response()->json([
            'message' => 'Cita cancelada',
            'calendar_synced' => $result['calendar_synced'],
            'appointment' => $result['appointment']->toFullCalendarEvent(),
        ]);
    }

    /**
     * Remove the specified appointment
     */
    public function destroy(Appointment $appointment)
    {
        $this->authorize('delete', $appointment);

        $appointment->delete();

        return response()->json([
            'message' => 'Cita eliminada exitosamente',
        ]);
    }

    private function ensureDefaultAppointmentTypes(int $userId): void
    {
        if (AppointmentType::forUser($userId)->exists()) {
            return;
        }

        AppointmentType::create([
            'user_id' => $userId,
            'name' => 'Consulta de primera vez',
            'color' => '#17a2b8',
            'duration' => 30,
            'order' => 1,
        ]);

        AppointmentType::create([
            'user_id' => $userId,
            'name' => 'Consulta subsecuente',
            'color' => '#fd7e14',
            'duration' => 20,
            'order' => 2,
        ]);
    }

    private function canUpdateAppointmentStatus(User $actor, Appointment $appointment): bool
    {
        if ((int) $actor->id === (int) $appointment->user_id) {
            return true;
        }

        $actorDoctorId = (int) (Doctor::query()->where('user_id', $actor->id)->value('id') ?? 0);
        if ($actorDoctorId > 0 && (int) $appointment->doctor_id === $actorDoctorId) {
            return true;
        }

        $organization = $actor->currentOrganization;
        if (! $organization) {
            return false;
        }

        $orgRole = strtolower(trim((string) optional(
            $organization->users()->where('users.id', $actor->id)->first()
        )->pivot?->role));

        $hasReceptionRole = $actor->hasAnyRole(['Asistente', 'Recepción', 'Recepcion']);
        $isReceptionByPivot = in_array($orgRole, ['reception', 'recepcion', 'recepción'], true);

        if (! ($hasReceptionRole || $isReceptionByPivot)) {
            return false;
        }

        $doctorUserId = (int) ($appointment->user_id ?: 0);
        if ($doctorUserId === 0 && $appointment->doctor_id) {
            $doctorUserId = (int) (Doctor::query()->whereKey($appointment->doctor_id)->value('user_id') ?? 0);
        }

        if ($doctorUserId === 0) {
            return false;
        }

        return $organization->users()->where('users.id', $doctorUserId)->exists();
    }

    private function notifyDoctorPatientArrived(Appointment $appointment, User $triggeredBy): void
    {
        $doctorUserId = (int) ($appointment->user_id ?: 0);
        if ($doctorUserId === 0 && $appointment->doctor_id) {
            $doctorUserId = (int) (Doctor::query()->whereKey($appointment->doctor_id)->value('user_id') ?? 0);
        }

        if ($doctorUserId <= 0 || $doctorUserId === (int) $triggeredBy->id) {
            return;
        }

        $patientName = trim((string) ($appointment->patient_display_name ?? $appointment->patient_name ?? 'Paciente'));
        $arrivalText = 'Paciente a llegado a Consultorio';

        Message::create([
            'sender_id' => $triggeredBy->id,
            'receiver_id' => $doctorUserId,
            'subject' => $arrivalText,
            'body' => "{$arrivalText}: {$patientName}",
        ]);
    }
}
