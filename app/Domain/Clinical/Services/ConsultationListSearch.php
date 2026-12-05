<?php

namespace App\Domain\Clinical\Services;

use App\Models\Consultation;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Búsqueda de las listas de consultas (lista general y pendientes de aprobación) en el servidor.
 *
 * Antes la página filtraba en el navegador solo las 15 filas que ya había traído. Aquí el término
 * se agrega como condición a la MISMA consulta de la lista, así que el alcance de visibilidad
 * (organización, médico que la creó, scope global DoctorPatientScope) sigue aplicando y la
 * paginación cuenta solo lo que coincide.
 *
 * Motor (regla 7): Meilisearch por Scout para pacientes y para el texto de la consulta, filtrado
 * por organización; los ids que regresa solo AMPLÍAN el OR dentro de la consulta acotada, nunca se
 * usan después de un take(). Siempre se suma el respaldo en BD (tokens con LIKE escapado): cubre
 * Meilisearch caído, el índice atrasado (SCOUT_QUEUE) y el tope de candidatos.
 */
final class ConsultationListSearch
{
    public const MIN_LENGTH = 2;

    public const MAX_LENGTH = 100;

    /** Tope de candidatos que se piden a Meilisearch por índice. */
    public const SCOUT_CANDIDATES = 500;

    /** Campos que puede usar cada lista. */
    public const FIELD_PATIENT = 'patient';

    public const FIELD_DOCTOR = 'doctor';

    public const FIELD_CREATED_BY_USER = 'created_by_user';

    public const FIELD_CREATOR = 'creator';

    public const FIELD_DIAGNOSIS = 'diagnosis';

    public const FIELD_REASON = 'reason';

    /**
     * Limpia el término que llega por la URL. Devuelve '' si no alcanza el mínimo.
     */
    public static function normalizeTerm(mixed $raw): string
    {
        $term = is_string($raw) ? trim($raw) : '';
        $term = mb_substr($term, 0, self::MAX_LENGTH, 'UTF-8');

        return mb_strlen($term, 'UTF-8') >= self::MIN_LENGTH ? $term : '';
    }

    /**
     * @param  array<int, string>  $fields
     */
    public function apply(Builder $query, string $term, int $organizationId, array $fields, User $user): Builder
    {
        $tokens = Patient::tokenizeSearch($term);
        if ($tokens === []) {
            return $query;
        }

        $patientIds = in_array(self::FIELD_PATIENT, $fields, true)
            ? $this->scoutKeys(fn () => Patient::search($term)->where('organization_id', $organizationId))
            : [];
        $consultationIds = in_array(self::FIELD_REASON, $fields, true)
            ? $this->scoutKeys(fn () => Consultation::search($term)->where('organization_id', $organizationId))
            : [];

        // Un paciente cuenta para la búsqueda solo si el usuario lo puede ver: visibleTo() más el scope
        // global de Patient (que además corta los accesos de invitado vencidos). Igual en los dos caminos;
        // si no, los ids de Meilisearch servirían de oráculo sobre pacientes que ya no ve (revisión B1).
        $visiblePatient = fn ($p) => $p->visibleTo($user);

        return $query->where(function (Builder $q) use ($fields, $term, $tokens, $patientIds, $consultationIds, $visiblePatient) {
            if ($patientIds) {
                $q->orWhere(fn ($w) => $w->whereIn('consultations.patient_id', $patientIds)->whereHas('patient', $visiblePatient));
            }
            if ($consultationIds) {
                $q->orWhereIn('consultations.id', $consultationIds);
            }

            // Respaldo en BD: cada token debe estar en algún campo de la misma entidad.
            if (in_array(self::FIELD_PATIENT, $fields, true)) {
                $q->orWhereHas('patient', fn ($p) => $visiblePatient($p)->searchTokens($term));
            }
            if (in_array(self::FIELD_DOCTOR, $fields, true)) {
                $q->orWhereHas('doctor', fn ($d) => $this->whereTokens($d, $tokens, ['first_name', 'paternal_last_name', 'maternal_last_name']));
            }
            if (in_array(self::FIELD_CREATED_BY_USER, $fields, true)) {
                $q->orWhereHas('createdByUser', fn ($u) => $this->whereTokens($u, $tokens, ['name']));
            }
            if (in_array(self::FIELD_CREATOR, $fields, true)) {
                $q->orWhereHas('creator', fn ($u) => $this->whereTokens($u, $tokens, ['name']));
            }
            if (in_array(self::FIELD_DIAGNOSIS, $fields, true)) {
                $q->orWhereHas('diagnoses', fn ($dx) => $this->whereTokens($dx, $tokens, ['code', 'description']));
            }
            if (in_array(self::FIELD_REASON, $fields, true)) {
                // El motivo se busca siempre en BD (cubre el índice atrasado). Las notas (subjetivo,
                // análisis y plan) son texto largo: un LIKE sobre ellas en cada tecla cuesta, así que en
                // BD solo se buscan cuando Meilisearch no respondió ($consultationIds === null). Con
                // Meilisearch arriba las cubre su índice (Consultation::toSearchableArray).
                $columns = ['consultations.reason'];
                if ($consultationIds === null) {
                    array_push($columns, 'consultations.subjective', 'consultations.assessment', 'consultations.plan');
                }
                $q->orWhere(fn ($r) => $this->whereTokens($r, $tokens, $columns));
            }
        });
    }

    /**
     * @param  array<int, string>  $tokens
     * @param  array<int, string>  $columns
     */
    private function whereTokens($query, array $tokens, array $columns)
    {
        foreach ($tokens as $token) {
            $needle = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $token).'%';
            $query->where(function ($q) use ($columns, $needle) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', $needle);
                }
            });
        }

        return $query;
    }

    /**
     * Ids de Meilisearch, o null si Scout falla (la búsqueda sigue por BD).
     *
     * @return array<int, int|string>|null
     */
    private function scoutKeys(callable $builder): ?array
    {
        try {
            return $builder()->take(self::SCOUT_CANDIDATES)->keys()->all();
        } catch (\Throwable $e) {
            Log::warning('Búsqueda de consultas: Scout no respondió, se usa solo BD', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
