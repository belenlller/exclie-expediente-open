<?php

namespace App\Domain\Clinical\Services;

use App\Models\ConsultationDiagnosis;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Orden de la lista general de consultas en el servidor (parámetros `sort` y `direction`).
 *
 * Antes la tabla ordenaba en el navegador solo la página visible; con la paginación en el servidor
 * el orden también va al servidor, para las mismas columnas que antes se podían ordenar. Lista blanca
 * de columnas y dirección validada: cualquier otro valor cae al orden por omisión (fecha, más
 * reciente primero). El nombre del paciente sale de una subconsulta con el scope global de Patient,
 * así que un paciente que el usuario no ve ordena como vacío y no revela su nombre por posición.
 */
final class ConsultationListSort
{
    public const COLUMNS = ['consulted_at', 'patient', 'doctor', 'diagnosis', 'vitals'];

    /**
     * @return array{sort: string|null, direction: string}
     */
    public static function normalize(mixed $sort, mixed $direction): array
    {
        $sort = is_string($sort) && in_array($sort, self::COLUMNS, true) ? $sort : null;
        $direction = is_string($direction) && strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return ['sort' => $sort, 'direction' => $sort === null ? 'desc' : $direction];
    }

    public function apply(Builder $query, ?string $sort, string $direction): Builder
    {
        $dir = $direction === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'patient' => $query->orderBy(
                Patient::query()
                    ->selectRaw("CONCAT_WS(' ', first_name, paternal_last_name, maternal_last_name)")
                    ->whereColumn('patients.id', 'consultations.patient_id')
                    ->limit(1),
                $dir
            ),
            'doctor' => $query
                ->orderBy(
                    Doctor::query()
                        ->selectRaw("CONCAT_WS(' ', first_name, paternal_last_name, maternal_last_name)")
                        ->whereColumn('doctors.id', 'consultations.doctor_id')
                        ->limit(1),
                    $dir
                )
                ->orderBy(
                    User::query()->select('name')->whereColumn('users.id', 'consultations.created_by_user_id')->limit(1),
                    $dir
                ),
            'diagnosis' => $query->orderBy(
                ConsultationDiagnosis::query()
                    ->selectRaw("CASE WHEN code_system = 'custom' THEN description ELSE CONCAT(COALESCE(code, ''), ' - ', COALESCE(description, '')) END")
                    ->whereColumn('consultation_diagnoses.consultation_id', 'consultations.id')
                    ->orderByDesc('is_primary')
                    ->orderBy('id')
                    ->limit(1),
                $dir
            ),
            'vitals' => $query->orderBy('consultations.bp_systolic', $dir)->orderBy('consultations.temperature_c', $dir),
            'consulted_at' => $query->orderBy('consultations.consulted_at', $dir),
            default => null,
        };

        // Desempate estable para que la paginación no repita ni salte filas.
        return $query->orderByDesc('consultations.consulted_at')->orderByDesc('consultations.id');
    }
}
