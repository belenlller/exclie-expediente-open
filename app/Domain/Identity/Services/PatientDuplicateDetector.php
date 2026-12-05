<?php

namespace App\Domain\Identity\Services;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Detección de probables pacientes duplicados dentro de una organización.
 *
 * Clave: nombre + apellido paterno + apellido materno + fecha de nacimiento, normalizados
 * (mayúsculas, sin acentos, sin signos, espacios colapsados). La CURP, cuando existe, es una
 * segunda clave independiente. Las fechas basura (nula, 1969-12-31 / 1970-01-01 del timestamp 0
 * del legacy, anteriores a 1900 o futuras) NO sirven de clave: un grupo de 1,390 pacientes con
 * 1969-12-31 en PROD era un artefacto, no un duplicado real.
 *
 * Nunca escribe; solo devuelve ids y datos mínimos para que el usuario decida.
 */
final class PatientDuplicateDetector
{
    /** Fechas que el legacy usaba como "sin dato" (timestamp 0 en UTC y en hora local). */
    public const JUNK_BIRTH_DATES = ['1969-12-31', '1970-01-01'];

    public static function normalize(?string $value): string
    {
        $value = Str::ascii((string) $value);
        $value = strtoupper($value);
        $value = preg_replace('/[^A-Z0-9 ]+/', ' ', $value);

        return trim(preg_replace('/\s+/', ' ', $value));
    }

    /** Fecha Y-m-d utilizable como clave, o null si es basura/vacía. */
    public static function usableBirthDate(mixed $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }
        try {
            $d = $date instanceof \DateTimeInterface ? Carbon::instance($date) : Carbon::parse($date);
        } catch (\Throwable) {
            return null;
        }
        $ymd = $d->format('Y-m-d');
        if (in_array($ymd, self::JUNK_BIRTH_DATES, true) || $d->year < 1900 || $d->isAfter(now()->endOfDay())) {
            return null;
        }

        return $ymd;
    }

    /** Clave de nombre+fecha, o null si faltan nombre/apellido o la fecha es basura. */
    public static function nameKey(?string $first, ?string $paternal, ?string $maternal, mixed $birthDate): ?string
    {
        $date = self::usableBirthDate($birthDate);
        $first = self::normalize($first);
        $paternal = self::normalize($paternal);
        if ($date === null || $first === '' || $paternal === '') {
            return null;
        }

        return $first.'|'.$paternal.'|'.self::normalize($maternal).'|'.$date;
    }

    public static function curpKey(?string $curp): ?string
    {
        $curp = strtoupper(preg_replace('/\s+/', '', (string) $curp));

        return strlen($curp) === 18 ? $curp : null;
    }

    /**
     * Posibles duplicados de un paciente que se está dando de alta.
     *
     * @param  array{first_name?: ?string, paternal_last_name?: ?string, maternal_last_name?: ?string, birth_date?: mixed, curp?: ?string}  $data
     * @return array{visibles: list<array<string, mixed>>, ocultos: int}
     *                                                                   `visibles`: los que el usuario puede abrir (datos mínimos para reconocerlos);
     *                                                                   `ocultos`: cuántos más existen en la organización que el usuario no ve (sin datos).
     */
    public function findForNewPatient(int $orgId, array $data, User $user): array
    {
        $key = self::nameKey($data['first_name'] ?? null, $data['paternal_last_name'] ?? null, $data['maternal_last_name'] ?? null, $data['birth_date'] ?? null);
        $curp = self::curpKey($data['curp'] ?? null);
        if ($key === null && $curp === null) {
            return ['visibles' => [], 'ocultos' => 0];
        }

        $candidates = DB::table('patients')
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->where(function ($q) use ($key, $curp, $data) {
                if ($key !== null) {
                    // La collation utf8mb4_unicode_ci ya ignora acentos y mayúsculas: usa idx_patients_org_fullname.
                    $q->orWhere(fn ($w) => $w->where('paternal_last_name', trim((string) $data['paternal_last_name']))
                        ->where('birth_date', self::usableBirthDate($data['birth_date'])));
                }
                if ($curp !== null) {
                    $q->orWhere('curp', $curp);
                }
            })
            ->limit(50)
            ->get(['id', 'first_name', 'paternal_last_name', 'maternal_last_name', 'birth_date', 'curp']);

        $matches = [];
        foreach ($candidates as $c) {
            $byName = $key !== null && self::nameKey($c->first_name, $c->paternal_last_name, $c->maternal_last_name, $c->birth_date) === $key;
            $byCurp = $curp !== null && self::curpKey($c->curp) === $curp;
            if ($byName || $byCurp) {
                $matches[(int) $c->id] = $byCurp ? 'curp' : 'nombre_fecha';
            }
        }
        if ($matches === []) {
            return ['visibles' => [], 'ocultos' => 0];
        }

        $visible = Patient::withoutGlobalScopes()
            ->visibleTo($user)
            ->whereIn('id', array_keys($matches))
            ->whereNull('deleted_at')
            ->get(['id', 'public_id', 'first_name', 'paternal_last_name', 'maternal_last_name', 'birth_date']);

        return [
            'visibles' => $visible->map(fn (Patient $p) => [
                'id' => $p->id,
                'nombre' => trim($p->first_name.' '.$p->paternal_last_name.' '.$p->maternal_last_name),
                'fecha_nacimiento' => $p->birth_date ? Carbon::parse($p->birth_date)->format('Y-m-d') : null,
                'coincide_por' => $matches[$p->id],
            ])->values()->all(),
            'ocultos' => count($matches) - $visible->count(),
        ];
    }

    /**
     * Grupos de probables duplicados de una organización (solo ids).
     *
     * @param  ?User  $user  si se indica, solo considera pacientes visibles para ese usuario.
     * @return array{grupos: list<array{criterio: string, clave_hash: string, ids: list<int>, legacy: int, nativos: int}>, excluidos_fecha_basura: int}
     */
    public function groups(int $orgId, ?User $user = null, int $chunk = 5000): array
    {
        $byName = [];
        $byCurp = [];
        $legacy = [];
        $junk = 0;

        $query = Patient::withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->select(['id', 'legacy_id', 'first_name', 'paternal_last_name', 'maternal_last_name', 'birth_date', 'curp']);
        if ($user) {
            $query->visibleTo($user);
        }

        $query->toBase()->chunkById($chunk, function ($rows) use (&$byName, &$byCurp, &$legacy, &$junk) {
            foreach ($rows as $r) {
                $id = (int) $r->id;
                $legacy[$id] = $r->legacy_id !== null;
                $k = self::nameKey($r->first_name, $r->paternal_last_name, $r->maternal_last_name, $r->birth_date);
                if ($k !== null) {
                    $byName[$k][] = $id;
                } elseif (self::normalize($r->first_name) !== '' && self::usableBirthDate($r->birth_date) === null) {
                    $junk++;
                }
                if ($c = self::curpKey($r->curp)) {
                    $byCurp[$c][] = $id;
                }
            }
        }, 'id');

        $groups = [];
        $seen = [];
        foreach (['nombre_fecha' => $byName, 'curp' => $byCurp] as $criterio => $map) {
            foreach ($map as $k => $ids) {
                if (count($ids) < 2) {
                    continue;
                }
                sort($ids);
                $sig = implode(',', $ids);
                if (isset($seen[$sig])) {
                    continue; // mismo grupo por nombre y por CURP
                }
                $seen[$sig] = true;
                $nLegacy = count(array_filter($ids, fn ($id) => $legacy[$id]));
                // La clave lleva nombre y fecha: en el reporte solo va su hash (PHI fuera de archivos).
                $groups[] = ['criterio' => $criterio, 'clave_hash' => substr(hash('sha256', $k), 0, 12), 'ids' => $ids, 'legacy' => $nLegacy, 'nativos' => count($ids) - $nLegacy];
            }
        }
        usort($groups, fn ($a, $b) => count($b['ids']) <=> count($a['ids']) ?: $a['ids'][0] <=> $b['ids'][0]);

        return ['grupos' => $groups, 'excluidos_fecha_basura' => $junk];
    }
}
