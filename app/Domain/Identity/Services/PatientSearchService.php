<?php

namespace App\Domain\Identity\Services;

use App\Models\Patient;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Búsqueda de pacientes por nombre, teléfono o fecha de nacimiento, con la regla de la barra superior
 * (`DashboardController::searchPatients`): id interno exacto primero, luego los tocados en las últimas 24 h
 * (el índice de Meilisearch va con desfase), luego Meilisearch filtrado por organización y recortado en la BD con
 * `visibleTo`, y si falta, el complemento por tokens (`Patient::scopeSearchTokens`). Si Meilisearch falla, solo
 * tokens. Lo que agrega:
 * - fecha de nacimiento en formatos de México (`03/08/1984`, `3-8-84`, `1984-08-03`), sola o junto al nombre;
 * - teléfono escrito con espacios o guiones (`55 1234 5678`) como un solo número.
 *
 * Devuelve ids en orden de relevancia; quien llama carga las filas que necesita, siempre con `visibleTo`.
 * Pensado para que la barra superior lo use también y las dos den lo mismo.
 */
class PatientSearchService
{
    /** Tope de candidatos que se piden a Meilisearch (su maxTotalHits por omisión es 1000). */
    private const MEILI_TAKE = 1000;

    /**
     * @param  Closure(Builder): void|null  $constrain  filtros extra (sexo, edad) aplicados en cada consulta a la BD
     * @return array{ids: list<int>, truncated: bool}
     */
    public function search(User $user, string $term, int $limit, ?Closure $constrain = null): array
    {
        $parsed = $this->parse($term);
        $text = $parsed['text'];
        $birthDate = $parsed['birth_date'];

        if ($text === '' && $birthDate === null) {
            return ['ids' => [], 'truncated' => false];
        }

        $base = function () use ($user, $birthDate, $constrain): Builder {
            $query = Patient::visibleTo($user);
            if ($birthDate !== null) {
                $query->where('patients.birth_date', $birthDate);
            }
            if ($constrain !== null) {
                $constrain($query);
            }

            return $query;
        };

        // Una fila de más para saber si hubo recorte.
        $want = $limit + 1;
        $ids = [];

        if ($text === '') {
            // Solo fecha de nacimiento: igualdad exacta, sin Meilisearch ni tokens.
            $ids = $this->alphabetical($base())->limit($want)->pluck('patients.id')->all();
        } else {
            $isPhone = $this->looksLikePhone($text);
            $tokens = $isPhone ? preg_replace('/\D+/', '', $text) : $text;

            try {
                $meiliIds = [];
                if (! $isPhone) {
                    $candidates = Patient::search($text)
                        ->where('organization_id', (int) $user->current_organization_id)
                        ->take(self::MEILI_TAKE)
                        ->keys()
                        ->map(fn ($id) => (int) $id)
                        ->all();

                    if ($candidates !== []) {
                        $visible = $base()->whereIn('patients.id', $candidates)->pluck('patients.id')->map(fn ($id) => (int) $id)->all();
                        $position = array_flip($candidates);
                        usort($visible, fn ($a, $b) => $position[$a] <=> $position[$b]);
                        $meiliIds = $visible;
                    }
                }

                $recent = $this->alphabetical($base())
                    ->where('patients.updated_at', '>', now()->subDay())
                    ->searchTokens($tokens)
                    ->whereNotIn('patients.id', $meiliIds)
                    ->limit($want)
                    ->pluck('patients.id')
                    ->all();

                $ids = array_merge($recent, $meiliIds);

                if (count($ids) < $want) {
                    $extra = $this->alphabetical($base()->searchTokens($tokens))
                        ->whereNotIn('patients.id', $ids)
                        ->limit($want - count($ids))
                        ->pluck('patients.id')
                        ->all();
                    $ids = array_merge($ids, $extra);
                }
            } catch (\Throwable $e) {
                Log::warning('Búsqueda de pacientes: Meilisearch falló, se usa la búsqueda por tokens', ['error' => $e->getMessage()]);
                $ids = $this->alphabetical($base()->searchTokens($tokens))->limit($want)->pluck('patients.id')->all();
            }

            // Id interno exacto (el de la URL del expediente) va primero, igual que en la barra.
            if (ctype_digit($text) && strlen($text) <= 12) {
                $byId = $base()->whereKey((int) $text)->pluck('patients.id')->all();
                $ids = array_merge($byId, $ids);
            }
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));

        return [
            'ids' => array_slice($ids, 0, $limit),
            'truncated' => count($ids) > $limit,
        ];
    }

    /**
     * Separa del término las fechas de nacimiento; el resto se busca como nombre o teléfono.
     *
     * @return array{text: string, birth_date: ?string}
     */
    public function parse(string $term): array
    {
        $tokens = preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $birthDate = null;
        $rest = [];

        foreach ($tokens as $token) {
            $date = $birthDate === null ? $this->parseBirthDate($token) : null;
            if ($date !== null) {
                $birthDate = $date;

                continue;
            }
            $rest[] = $token;
        }

        return ['text' => implode(' ', $rest), 'birth_date' => $birthDate];
    }

    /**
     * Día/mes/año (`03/08/1984`, `3-8-84`, `3.8.1984`) o año-mes-día (`1984-08-03`). Una fecha de nacimiento nunca
     * es futura respecto a hoy en la zona de la organización: con año de dos dígitos se toma el siglo que la deja en
     * hoy o antes (el 28-nov-2026, `3/12/26` es 1926-12-03); con año de cuatro dígitos, una fecha futura no cuenta
     * como fecha. Devuelve `Y-m-d` o null.
     */
    public function parseBirthDate(string $token): ?string
    {
        $twoDigitYear = false;
        if (preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/', $token, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2}|\d{4})$/', $token, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if (strlen($m[3]) === 2) {
                $twoDigitYear = true;
                $year += 2000;
            }
        } else {
            return null;
        }

        $today = orgNow()->format('Y-m-d');
        $date = checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;

        if ($twoDigitYear && ($date === null || $date > $today)) {
            // El siglo anterior (el 29 de febrero puede existir en uno y no en el otro).
            $year -= 100;
            $date = checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
        }

        if ($date === null || $year < 1880 || $date > $today) {
            return null;
        }

        return $date;
    }

    /** Solo dígitos y separadores de teléfono, con al menos 7 dígitos. */
    public function looksLikePhone(string $text): bool
    {
        if (! preg_match('/^\+?[\d\s\-().]+$/', $text)) {
            return false;
        }

        return strlen((string) preg_replace('/\D+/', '', $text)) >= 7;
    }

    private function alphabetical(Builder $query): Builder
    {
        return $query->orderBy('patients.first_name')->orderBy('patients.paternal_last_name')->orderBy('patients.id');
    }
}
