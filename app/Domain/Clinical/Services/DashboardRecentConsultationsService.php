<?php

namespace App\Domain\Clinical\Services;

use App\Models\Consultation;
use App\Models\User;

/**
 * «Últimas consultas» del tablero de inicio. Misma regla de visibilidad que tenía el tablero anterior (a87eccb2,
 * DashboardController::index): consultas del establecimiento actual con Consultation::visibleTo (y el scope global),
 * las cinco más recientes por fecha de consulta.
 *
 * Es costosa (visibleTo trae la lista de pacientes visibles), así que el tablero la pide solo cuando el bloque se
 * abre, como propiedad perezosa de Inertia.
 */
final class DashboardRecentConsultationsService
{
    /**
     * @return list<array{id: int, date: ?string, time: ?string, patient: string, patient_id: int, doctor: ?string}>
     */
    public function forUser(User $user, int $limit = 5): array
    {
        return Consultation::query()
            ->where('organization_id', (int) ($user->current_organization_id ?? 0))
            ->visibleTo($user)
            ->with([
                'patient:id,first_name,paternal_last_name',
                'doctor:id,first_name,paternal_last_name',
            ])
            ->orderByDesc('consulted_at')
            ->limit($limit)
            ->get()
            ->map(fn (Consultation $c) => [
                'id' => (int) $c->id,
                // Hora de pared del establecimiento: se muestra tal cual, sin convertir de zona.
                'date' => $c->consulted_at?->format('d/m/Y'),
                'time' => $c->consulted_at?->format('H:i'),
                'patient' => $c->patient ? trim($c->patient->first_name.' '.$c->patient->paternal_last_name) : 'Paciente',
                'patient_id' => (int) $c->patient_id,
                'doctor' => $c->doctor ? trim($c->doctor->first_name.' '.$c->doctor->paternal_last_name) : null,
            ])
            ->values()
            ->all();
    }
}
