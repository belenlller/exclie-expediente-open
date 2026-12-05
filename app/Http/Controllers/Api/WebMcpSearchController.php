<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Medication;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lightweight API endpoints consumed by the WebMCP imperative tools.
 * All endpoints are protected by auth:sanctum and scoped to the
 * authenticated user's current organization.
 */
class WebMcpSearchController extends Controller
{
    public function searchPatients(Request $request): JsonResponse
    {
        // Datos de pacientes para un agente de IA: solo personal clínico (gate ia-clinica, ClinicalAiAccess, 2026-11-28).
        // Hoy los únicos tokens Sanctum son de la app del paciente.
        $this->authorize('ia-clinica');
        $query = $request->get('q', '');
        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $user = $request->user();
        $orgId = (int) ($user->current_organization_id ?? 0);

        // Meilisearch primero, fallback a searchTokens (LIKE) si Meilisearch falla.
        try {
            $candidateIds = Patient::search($query)
                ->where('organization_id', $orgId)
                ->take(60)
                ->keys()
                ->all();

            $rawPatients = Patient::query()
                ->whereIn('id', $candidateIds)
                ->visibleTo($user)
                ->limit(20)
                ->get()
                ->sortBy(fn ($p) => array_search($p->id, $candidateIds))
                ->values();
        } catch (\Throwable $e) {
            \Log::warning('Meilisearch fallback to LIKE (WebMcpSearch)', ['error' => $e->getMessage()]);
            $rawPatients = Patient::visibleTo($user)
                ->searchTokens($query)
                ->limit(20)
                ->get();
        }

        $patients = $rawPatients->map(fn (Patient $p) => [
            'id' => $p->id,
            'name' => $p->full_name,
            'email' => $p->email,
            'phone' => $p->mobile_phone,
            'curp' => $p->curp,
            'birth_date' => $p->birth_date,
            'sex' => $p->sex,
            'blood_type' => $p->blood_type,
        ]);

        return response()->json($patients);
    }

    public function getPatient(Request $request, int $id): JsonResponse
    {
        $this->authorize('ia-clinica');
        $orgId = (int) $request->user()->current_organization_id;

        $patient = Patient::where('organization_id', $orgId)->findOrFail($id);

        // Misma visibilidad que el expediente: sin view_all_consultations, solo las que escribió (2026-11-28).
        $ownerId = app(\App\Domain\Clinical\Services\ClinicalAiAccess::class)->consultationOwnerFilter($patient, $request->user());
        $patient->load(['consultations' => fn ($q) => $q
            ->when($ownerId !== null, fn ($q) => $q->where('created_by_user_id', $ownerId))
            ->latest('consulted_at')->take(5)]);

        return response()->json([
            'id' => $patient->id,
            'name' => $patient->full_name,
            'email' => $patient->email,
            'phone' => $patient->mobile_phone,
            'birth_date' => $patient->birth_date,
            'sex' => $patient->sex,
            'blood_type' => $patient->blood_type,
            'curp' => $patient->curp,
            'marital_status' => $patient->marital_status,
            'occupation' => $patient->occupation,
            'recent_consultations' => $patient->consultations->map(fn (Consultation $c) => [
                'id' => $c->id,
                'date' => $c->consulted_at?->format('Y-m-d'),
                'reason' => $c->reason,
                'assessment' => $c->assessment,
            ]),
        ]);
    }

    public function searchConsultations(Request $request): JsonResponse
    {
        $this->authorize('ia-clinica');
        $query = $request->get('q', '');
        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $builder = Consultation::search($query)
            ->query(fn ($q) => $q->visibleTo($request->user())->with('patient:id,first_name,paternal_last_name,maternal_last_name'));

        $consultations = $builder
            ->take(20)
            ->get()
            ->map(fn (Consultation $c) => [
                'id' => $c->id,
                'patient_name' => $c->patient?->full_name,
                'date' => $c->consulted_at?->format('Y-m-d'),
                'reason' => $c->reason,
                'assessment' => $c->assessment,
            ]);

        return response()->json($consultations);
    }

    public function searchMedications(Request $request): JsonResponse
    {
        $query = $request->get('q', '');
        if (strlen($query) < 2) {
            return response()->json([]);
        }

        $medications = Medication::search($query)
            ->query(fn ($q) => $q->visibleTo($request->user()))
            ->take(20)
            ->get()
            ->map(fn (Medication $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'generic_name' => $m->generic_name,
                'presentation' => $m->presentation,
                'concentration' => $m->concentration,
                'laboratory' => $m->laboratory,
            ]);

        return response()->json($medications);
    }

    public function upcomingAppointments(Request $request): JsonResponse
    {
        $this->authorize('ia-clinica');
        $date = $request->get('date', now()->format('Y-m-d'));
        $daysAhead = (int) $request->get('days_ahead', 1);
        $userId = $request->user()->id;

        $appointments = Appointment::where('user_id', $userId)
            ->whereBetween('start', [
                $date,
                now()->parse($date)->addDays($daysAhead)->endOfDay()->format('Y-m-d H:i:s'),
            ])
            ->with('patient:id,first_name,paternal_last_name,maternal_last_name')
            ->orderBy('start')
            ->take(50)
            ->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'patient_name' => $a->patient?->full_name ?? $a->patient_name,
                'title' => $a->title,
                'start' => $a->start?->format('Y-m-d H:i'),
                'end' => $a->end?->format('Y-m-d H:i'),
                'status' => $a->status,
            ]);

        return response()->json($appointments);
    }
}
