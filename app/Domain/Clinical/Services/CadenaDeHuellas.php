<?php

namespace App\Domain\Clinical\Services;

use App\Models\BitacoraCadena;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Cadena de huellas de la bitácora (NOM-024 6.6.1: trazabilidad y no repudio; 6.3.4 y 6.6.2: registro inalterable).
 *
 * Diseño (revisión de Auditoría del 29-nov-2026): «insertar y sellar después».
 *
 * - Escribir es un INSERT simple, dentro de la transacción de quien registra si la hay: no toma ningún candado de la
 *   cadena, así que ninguna transacción clínica ni comando largo retiene a nadie, y el renglón nunca se pierde porque
 *   la cadena esté ocupada. Nace «pendiente de sellar» (chain_seq, prev_hash y chain_hash en NULL) y con su cadena
 *   (chain_org_id: una cadena por tabla y establecimiento; 0 = sin establecimiento).
 * - Solo se sella lo que tiene created_at dentro de los últimos SELLAR_HASTA_MINUTOS (N = 15): un renglón metido con
 *   fecha vieja o futura se queda pendiente y la verificación lo marca; dentro de cada cadena las fechas no retroceden
 *   más de N minutos (más la holgura de reloj).
 * - Sellar es aparte, después del commit, en una transacción propia y corta: se toma el renglón de la cadena del
 *   establecimiento en bitacora_cadenas con FOR UPDATE SKIP LOCKED (si otro proceso ya está sellando esa cadena, no se
 *   espera: lo pendiente lo sella él, el siguiente o el sellador programado de cada minuto) y a cada pendiente, en
 *   orden de id, se le pone su número (chain_seq), la huella del anterior y la suya. Es el único UPDATE que la
 *   aplicación hace sobre la bitácora: de NULL a su sello, una vez (WHERE chain_seq IS NULL).
 * - Huella = SHA-256 de versión, tabla, cadena, número, huella anterior y las columnas de COLUMNAS en orden. Cambiar un
 *   renglón rompe su huella; quitar uno deja un hueco en la numeración; el índice único (chain_org_id, chain_seq)
 *   impide dos renglones con el mismo número en una cadena.
 *
 * Establecimientos distintos nunca se esperan entre sí (cada uno tiene su cadena). Las cadenas de la demo (la cuenta
 * compartida y los sandboxes) se sellan igual, pero la verificación no las revisa: la limpieza de la demo borra en duro
 * y las llaves en cascada se llevan sus renglones. Que una cadena es de la demo se decide una vez, cuando nace, y queda
 * dentro de la huella de su arranque (huellaDeArranque con $demo): volver «demo» después a un establecimiento real
 * (cambiarle el slug y agregarle una sesión demo) no hace que se omita su cadena.
 *
 * Lo anterior al arranque no se sella, pero se cuenta: el arranque guarda cuántos renglones previos había fuera de la
 * demo (contarPrevios) y la verificación los vuelve a contar. Una cadena que tiene arranque y se quedó sin renglones
 * también es rotura.
 *
 * Límite conocido: borrar los últimos renglones de una cadena (no todos) no deja hueco; la verificación diaria escribe
 * en el log del servidor el último número y huella de cada cadena para compararlos (ancla).
 */
final class CadenaDeHuellas
{
    public const VERSION = 'exclie-bitacora-v1';

    /**
     * N: el sellador no sella un renglón cuyo created_at tenga más de N minutos (ni uno fechado más allá de
     * FUTURO_TOLERADO_MINUTOS): un INSERT directo con fecha vieja se queda sin sello y la verificación lo marca. Lo normal
     * es sellar en el mismo segundo (después del commit) o en el siguiente minuto (sellador programado).
     */
    public const SELLAR_HASTA_MINUTOS = 15;

    /** Un pendiente más viejo que esto ya no se va a sellar: es rotura. */
    public const PENDIENTE_RECIENTE_MINUTOS = self::SELLAR_HASTA_MINUTOS;

    /** Holgura de reloj hacia adelante para created_at. */
    public const FUTURO_TOLERADO_MINUTOS = 2;

    public const SELLAR_POR_TANDA = 500;

    /**
     * Columnas que entran a la huella, en orden fijo. Una columna que se agregue después a la tabla no entra sola:
     * cambiar esta lista cambia todas las huellas, así que sería una versión nueva (v2) con su propio arranque.
     */
    public const COLUMNAS = [
        'audit_logs' => ['organization_id', 'actor_user_id', 'action', 'entity_type', 'entity_id', 'ip_address', 'user_agent', 'context', 'created_at'],
        'patient_record_views' => ['patient_id', 'user_id', 'organization_id', 'action', 'route', 'ip', 'user_agent', 'via', 'tool', 'created_at'],
        'consultation_versions' => ['consultation_id', 'version', 'snapshot', 'edited_by_user_id', 'edit_reason', 'ip_address', 'user_agent', 'created_at', 'updated_at'],
    ];

    /** @var array<string, array{despues_de_id: int, previos: int, fecha: string, huella: string}> arranque global por tabla */
    private static array $arranques = [];

    private static bool $sinSkipLocked = false;

    /** @var array<string, array{0: string, 1: int}>|null cadenas por sellar al cerrar la tanda en curso (enTanda) */
    private static ?array $tanda = null;

    /**
     * Agrega el renglón (modelo sin guardar, ya lleno) a su bitácora como pendiente de sellar y deja programado el sello
     * para cuando se confirme la transacción en curso (o de inmediato si no hay). Si el INSERT falla, el error sube: lo
     * atrapa el registrador, que nunca tumba la acción.
     */
    public static function agregar(Model $renglon, ?int $organizacionId): void
    {
        $tabla = $renglon->getTable();
        if (! isset(self::COLUMNAS[$tabla])) {
            throw new InvalidArgumentException("La tabla {$tabla} no tiene cadena de huellas.");
        }
        self::fecharSiFalta($renglon, $tabla);
        $cadenaOrg = max(0, (int) $organizacionId);
        $renglon->setAttribute('chain_org_id', $cadenaOrg);
        $renglon->save();

        if (self::$tanda !== null) {
            self::$tanda["{$tabla}:{$cadenaOrg}"] = [$tabla, $cadenaOrg];

            return;
        }
        self::programarSello($tabla, $cadenaOrg);
    }

    /**
     * Corre `$trabajo` juntando los sellos: cada cadena en la que escribió se sella una sola vez al terminar (después del
     * commit, si hay una transacción abierta), en vez de una vez por renglón. Para procesos que escriben muchos renglones
     * seguidos fuera de una transacción, como la copia completa (una lectura por paciente). Anidada, la tanda de afuera
     * es la que sella.
     */
    public static function enTanda(callable $trabajo): mixed
    {
        if (self::$tanda !== null) {
            return $trabajo();
        }
        self::$tanda = [];
        try {
            return $trabajo();
        } finally {
            $porSellar = self::$tanda;
            self::$tanda = null;
            foreach ($porSellar as [$tabla, $cadenaOrg]) {
                self::programarSello($tabla, $cadenaOrg);
            }
        }
    }

    private static function programarSello(string $tabla, int $cadenaOrg): void
    {
        DB::afterCommit(function () use ($tabla, $cadenaOrg) {
            try {
                self::sellar($tabla, $cadenaOrg);
            } catch (\Throwable $e) {
                // El renglón ya está guardado; queda pendiente y lo sella el sellador programado.
                Log::warning('Bitácora: el sello quedó pendiente', ['cadena' => "{$tabla}:{$cadenaOrg}", 'error' => self::mensaje($e)]);
            }
        });
    }

    /**
     * Sella los pendientes de una cadena, en una transacción propia y corta. Con `$esperar` en false (las peticiones)
     * no espera si otro proceso está sellando esa cadena; el sellador programado sí espera. Devuelve cuántos selló.
     */
    public static function sellar(string $tabla, int $cadenaOrg, bool $esperar = false): int
    {
        $desde = now()->subMinutes(self::SELLAR_HASTA_MINUTOS)->format('Y-m-d H:i:s');
        $hasta = now()->addMinutes(self::FUTURO_TOLERADO_MINUTOS)->format('Y-m-d H:i:s');
        $sellables = fn (int $despuesDeId) => DB::table($tabla)->where('chain_org_id', $cadenaOrg)->whereNull('chain_seq')
            ->where('id', '>', $despuesDeId)->whereBetween('created_at', [$desde, $hasta]);

        return DB::transaction(function () use ($tabla, $cadenaOrg, $esperar, $sellables) {
            // El renglón de la cadena trae su arranque: no hace falta leer el global en cada sello. Si la cadena no
            // existe, solo se crea cuando hay algo sellable: así no nace una cadena vacía.
            $candado = self::candado($tabla, $cadenaOrg, $esperar,
                fn () => $sellables(self::arranque($tabla)['despues_de_id'])->exists());
            if ($candado === null) {
                return 0;
            }

            $cabeza = DB::table($tabla)->where('chain_org_id', $cadenaOrg)->whereNotNull('chain_seq')
                ->orderByDesc('chain_seq')->first(['chain_seq', 'chain_hash']);
            $seq = (int) ($cabeza->chain_seq ?? 0);
            $prev = (string) ($cabeza->chain_hash ?? $candado->huella_arranque);

            // Lo que tiene fecha fuera de la ventana se queda pendiente: la verificación lo marca (sin_sello o fecha_futura).
            $pendientes = $sellables($candado->arranque_despues_de_id)->orderBy('id')->limit(self::SELLAR_POR_TANDA)
                ->get(array_merge(['id'], self::COLUMNAS[$tabla]));

            foreach ($pendientes as $r) {
                $seq++;
                $huella = self::huella($tabla, $cadenaOrg, $seq, $prev, (array) $r);
                $n = DB::table($tabla)->where('id', $r->id)->whereNull('chain_seq')
                    ->update(['chain_seq' => $seq, 'prev_hash' => $prev, 'chain_hash' => $huella]);
                if ($n !== 1) {
                    throw new \RuntimeException("El renglón {$tabla}#{$r->id} cambió mientras se sellaba.");
                }
                $prev = $huella;
            }

            return $pendientes->count();
        });
    }

    /**
     * Sellador programado (exclie:bitacora:sellar, cada minuto): asigna su cadena a los renglones que escribió el
     * código anterior durante un despliegue (chain_org_id NULL) y sella todo lo pendiente, esperando el candado.
     *
     * @return array<string, int> renglones sellados por tabla
     */
    public static function sellarTodo(): array
    {
        $hecho = [];
        foreach (array_keys(self::COLUMNAS) as $tabla) {
            $arranque = self::arranque($tabla);
            self::asignarCadenaASinCadena($tabla, $arranque['despues_de_id']);

            $orgs = DB::table($tabla)->whereNull('chain_seq')->where('id', '>', $arranque['despues_de_id'])
                ->whereNotNull('chain_org_id')->distinct()->pluck('chain_org_id');
            $hecho[$tabla] = 0;
            foreach ($orgs as $org) {
                do {
                    $n = self::sellar($tabla, (int) $org, esperar: true);
                    $hecho[$tabla] += $n;
                } while ($n === self::SELLAR_POR_TANDA);
            }
        }

        return $hecho;
    }

    /** Huella de un renglón sellado. */
    public static function huella(string $tabla, int $cadenaOrg, int $seq, ?string $anterior, array $atributos): string
    {
        $valores = [];
        foreach (self::COLUMNAS[$tabla] as $columna) {
            $v = $atributos[$columna] ?? null;
            $valores[] = match (true) {
                $v === null => null,
                is_bool($v) => $v ? '1' : '0',
                is_array($v) => json_encode($v),
                default => (string) $v,
            };
        }

        return hash('sha256', self::VERSION."\n".$tabla."\n".$cadenaOrg."\n".$seq."\n".(string) $anterior."\n"
            .json_encode($valores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Eslabón cero: deja constancia de cuántos renglones había y hasta qué id. `$cadena` es la tabla (arranque global,
     * lo crea la migración con esta misma fórmula escrita en ella) o «tabla:establecimiento» (el de cada cadena).
     * `$demo`: la cadena nació como de la demo (solo las de un establecimiento); va dentro de la huella, así que no se
     * puede cambiar sin rehacer el arranque.
     */
    public static function huellaDeArranque(string $cadena, int $despuesDeId, int $previos, string $fecha, bool $demo = false): string
    {
        return hash('sha256', self::VERSION."\narranque\n{$cadena}\n{$despuesDeId}\n{$previos}\n{$fecha}".($demo ? "\ndemo" : ''));
    }

    /**
     * Cómo nació la cadena según la huella de su arranque: 'real', 'demo' o null si no cuadra con ninguna (alterado).
     */
    private static function marca(BitacoraCadena $c): ?string
    {
        $fecha = (string) $c->getRawOriginal('arrancada_at');
        foreach (['real' => false, 'demo' => true] as $marca => $demo) {
            if (hash_equals(self::huellaDeArranque($c->cadena, $c->arranque_despues_de_id, $c->renglones_previos, $fecha, $demo), (string) $c->huella_arranque)) {
                return $marca;
            }
        }

        return null;
    }

    /** @return array<string, ?string> marca de cada cadena del establecimiento, por tabla */
    private static function marcasDe(int $org): array
    {
        $claves = array_map(fn ($t) => "{$t}:{$org}", array_keys(self::COLUMNAS));
        $marcas = [];
        foreach (BitacoraCadena::query()->whereIn('cadena', $claves)->get() as $c) {
            $marcas[strstr($c->cadena, ':', true)] = self::marca($c);
        }

        return $marcas;
    }

    /**
     * Renglones con id hasta `$hastaId` que no son de la demo: los que ninguna limpieza puede llevarse. En audit_logs son
     * todos (la limpieza de la demo los deja, con organization_id en NULL); en patient_record_views y consultation_versions
     * se descuentan los de establecimientos demo (la cascada los borra con el paciente o la consulta). La migración del
     * arranque cuenta exactamente igual (está escrito en ella, sin clases de la aplicación).
     */
    public static function contarPrevios(string $tabla, int $hastaId): int
    {
        $demo = DB::table('organizations')->select('id')->where(fn ($w) => $w->where('slug', (string) config('demo.org_slug'))
            ->orWhere(fn ($x) => $x->where('slug', 'like', 'demo-%')
                ->whereExists(fn ($e) => $e->selectRaw('1')->from('demo_sessions')->whereColumn('demo_sessions.organization_id', 'organizations.id'))));

        return match ($tabla) {
            'audit_logs' => DB::table('audit_logs')->where('id', '<=', $hastaId)->count(),
            'patient_record_views' => DB::table('patient_record_views')->where('id', '<=', $hastaId)
                ->where(fn ($w) => $w->whereNull('organization_id')->orWhereNotIn('organization_id', $demo))->count(),
            'consultation_versions' => DB::table('consultation_versions as v')->leftJoin('consultations as c', 'c.id', '=', 'v.consultation_id')
                ->where('v.id', '<=', $hastaId)->where(fn ($w) => $w->whereNull('c.organization_id')->orWhereNotIn('c.organization_id', $demo))->count(),
            default => throw new InvalidArgumentException("La tabla {$tabla} no tiene cadena de huellas."),
        };
    }

    /** Para pruebas: olvida el arranque global que este proceso ya leyó. */
    public static function olvidarArranques(): void
    {
        self::$arranques = [];
    }

    /** La cuenta demo compartida y los sandboxes (slug `demo-*` con sesión demo): sus cadenas no se verifican. */
    public static function esOrganizacionDemo(int $organizacionId): bool
    {
        if ($organizacionId <= 0) {
            return false;
        }
        $org = DB::table('organizations')->where('id', $organizacionId)->select('slug')
            ->selectSub(DB::table('demo_sessions')->selectRaw('1')->whereColumn('demo_sessions.organization_id', 'organizations.id')->limit(1), 'con_sesion_demo')
            ->first();
        $slug = (string) ($org->slug ?? '');

        return $slug !== '' && ($slug === (string) config('demo.org_slug') || (str_starts_with($slug, 'demo-') && (bool) $org->con_sesion_demo));
    }

    /**
     * Recorre las cadenas de una tabla y devuelve qué encontró. Roturas: `alterado` (el renglón ya no da su huella),
     * `eslabon` (no apunta al anterior), `hueco` (falta un número: se quitó o se movió un renglón), `sin_sello` (un
     * renglón posterior al arranque sigue sin sellar después de PENDIENTE_RECIENTE_MINUTOS, o perdió su sello),
     * `fecha_futura`, `fecha_decreciente` (ver verificarCadena),
     * `arranque_alterado`, `sin_arranque` y `cadena_ajena` (el renglón no está en la cadena de su establecimiento). Las
     * cadenas de la demo se omiten (ver omitida()).
     *
     * @return array<string, mixed>
     */
    public static function verificar(string $tabla, int $maxRoturas = 20): array
    {
        if (! isset(self::COLUMNAS[$tabla])) {
            throw new InvalidArgumentException("La tabla {$tabla} no tiene cadena de huellas.");
        }
        $r = ['tabla' => $tabla, 'arranque' => null, 'cadenas' => 0, 'omitidas' => 0, 'omitidos_renglones' => 0,
            'sellados' => 0, 'pendientes_recientes' => 0, 'roturas' => [], 'anclas' => []];

        $global = BitacoraCadena::query()->find($tabla);
        if (! $global) {
            $r['roturas'][] = ['cadena' => $tabla, 'id' => null, 'tipo' => 'sin_arranque'];

            return $r;
        }
        $fecha = (string) $global->getRawOriginal('arrancada_at');
        $previosHoy = self::contarPrevios($tabla, $global->arranque_despues_de_id);
        $r['arranque'] = ['despues_de_id' => $global->arranque_despues_de_id, 'renglones_previos' => $global->renglones_previos,
            'previos_hoy' => $previosHoy, 'fecha' => $fecha];
        if (! hash_equals(self::huellaDeArranque($tabla, $global->arranque_despues_de_id, $global->renglones_previos, $fecha), (string) $global->huella_arranque)) {
            $r['roturas'][] = ['cadena' => $tabla, 'id' => null, 'tipo' => 'arranque_alterado'];
        }
        if ($previosHoy !== $global->renglones_previos) {
            // Se borraron (o se metieron) renglones anteriores al arranque fuera de la demo.
            $r['roturas'][] = ['cadena' => $tabla, 'id' => null, 'tipo' => 'previos_cambiados'];
        }

        // Toda cadena con arranque o con renglones sellados: así sale también la que se quedó sin renglones.
        $omitir = [];
        $orgs = DB::table($tabla)->whereNotNull('chain_seq')->whereNotNull('chain_org_id')->distinct()->pluck('chain_org_id')
            ->merge(BitacoraCadena::query()->where('cadena', 'like', $tabla.':%')->pluck('cadena')
                ->filter(fn ($c) => preg_match('/^'.preg_quote($tabla, '/').':\d+$/', $c))->map(fn ($c) => substr($c, strlen($tabla) + 1)))
            ->map(fn ($o) => (int) $o)->unique()->sort()->values();
        foreach ($orgs as $org) {
            if (self::omitida($tabla, $org, $omitir)) {
                $r['omitidas']++;
                $r['omitidos_renglones'] += DB::table($tabla)->where('chain_org_id', $org)->whereNotNull('chain_seq')->count();

                continue;
            }
            $r['cadenas']++;
            self::verificarCadena($tabla, $org, $global, $r, $maxRoturas);
            if (count($r['roturas']) >= $maxRoturas) {
                return $r;
            }
        }

        self::verificarCadenaAsignada($tabla, $global->arranque_despues_de_id, $omitir, $r, $maxRoturas);
        if (count($r['roturas']) >= $maxRoturas) {
            return $r;
        }

        // Pendientes: los recientes son normales; los viejos (o sin cadena asignada) son rotura.
        $limite = now()->subMinutes(self::PENDIENTE_RECIENTE_MINUTOS)->format('Y-m-d H:i:s');
        $futuro = now()->addMinutes(self::FUTURO_TOLERADO_MINUTOS)->format('Y-m-d H:i:s');
        DB::table($tabla)->whereNull('chain_seq')->where('id', '>', $global->arranque_despues_de_id)
            ->select(['id', 'chain_org_id', 'created_at'])
            ->chunkById(1000, function ($renglones) use (&$r, &$omitir, $limite, $futuro, $maxRoturas, $tabla) {
                foreach ($renglones as $p) {
                    $org = $p->chain_org_id === null ? null : (int) $p->chain_org_id;
                    if ($org !== null && self::omitida($tabla, $org, $omitir)) {
                        continue;
                    }
                    if ((string) $p->created_at > $futuro) {
                        $tipo = 'fecha_futura';
                    } elseif ((string) $p->created_at >= $limite) {
                        $r['pendientes_recientes']++;

                        continue;
                    } else {
                        $tipo = 'sin_sello';
                    }
                    $r['roturas'][] = ['cadena' => $tabla.':'.($org ?? 'sin cadena'), 'id' => (int) $p->id, 'tipo' => $tipo];
                    if (count($r['roturas']) >= $maxRoturas) {
                        return false;
                    }
                }
            }, 'id');

        return $r;
    }

    /**
     * Se omite (no se revisa) solo la cadena que nació de la demo (marca en su arranque), si ninguna otra cadena del
     * mismo establecimiento nació real y el establecimiento sigue siendo demo o ya no existe (la limpieza lo borró).
     * Una cadena sin arranque, nacida real o alterada se revisa siempre, exista o no su establecimiento.
     *
     * @param  array<int, bool>  $cache  por establecimiento, dentro de una sola tabla
     */
    private static function omitida(string $tabla, int $org, array &$cache): bool
    {
        if ($org <= 0) {
            return false;
        }
        if (! isset($cache[$org])) {
            $marcas = self::marcasDe($org);
            $cache[$org] = ($marcas[$tabla] ?? null) === 'demo' && array_filter($marcas, fn ($m) => $m !== 'demo') === []
                && (! DB::table('organizations')->where('id', $org)->exists() || self::esOrganizacionDemo($org));
        }

        return $cache[$org];
    }

    /**
     * `cadena_ajena`: un renglón posterior al arranque cuya cadena no es la de su establecimiento, con la misma regla con
     * la que se asigna (organization_id del renglón, o de su consulta en las versiones; 0 si no tiene), o sellado sin
     * cadena. Única excepción: el renglón de la demo cuyo establecimiento ya se borró (la llave foránea de audit_logs
     * deja organization_id en NULL), que sigue en su cadena omitida.
     *
     * @param  array<int, bool>  $omitir
     */
    private static function verificarCadenaAsignada(string $tabla, int $despuesDeId, array &$omitir, array &$r, int $maxRoturas): void
    {
        $esVersion = $tabla === 'consultation_versions';
        $orgCol = $esVersion ? 'c.organization_id' : 't.organization_id';
        $q = DB::table("{$tabla} as t")->where('t.id', '>', $despuesDeId)
            ->where(function ($w) use ($orgCol) {
                $w->where(fn ($x) => $x->whereNull('t.chain_org_id')->whereNotNull('t.chain_seq'))
                    ->orWhere(fn ($x) => $x->whereNull($orgCol)->whereNotNull('t.chain_org_id')->where('t.chain_org_id', '<>', 0))
                    ->orWhere(fn ($x) => $x->whereNotNull($orgCol)->whereColumn('t.chain_org_id', '<>', $orgCol));
            });
        if ($esVersion) {
            $q->leftJoin('consultations as c', 'c.id', '=', 't.consultation_id');
        }

        $q->select(['t.id', 't.chain_org_id', DB::raw("{$orgCol} as org_renglon")])
            ->chunkById(1000, function ($renglones) use ($tabla, &$omitir, &$r, $maxRoturas) {
                foreach ($renglones as $x) {
                    $cadena = $x->chain_org_id === null ? null : (int) $x->chain_org_id;
                    $suya = $x->org_renglon === null ? null : (int) $x->org_renglon;
                    if ($cadena !== null && self::omitida($tabla, $cadena, $omitir)
                        && ($suya === null || self::omitida($tabla, $suya, $omitir))) {
                        continue;
                    }
                    $r['roturas'][] = ['cadena' => $tabla.':'.($cadena ?? 'sin cadena'), 'id' => (int) $x->id, 'tipo' => 'cadena_ajena'];
                    if (count($r['roturas']) >= $maxRoturas) {
                        return false;
                    }
                }
            }, 't.id', 'id');
    }

    private static function verificarCadena(string $tabla, int $org, BitacoraCadena $global, array &$r, int $maxRoturas): void
    {
        $clave = "{$tabla}:{$org}";
        $propia = BitacoraCadena::query()->find($clave);
        $fecha = (string) $global->getRawOriginal('arrancada_at');
        if (! $propia) {
            $r['roturas'][] = ['cadena' => $clave, 'id' => null, 'tipo' => 'sin_arranque'];
            $esperada = '';
        } else {
            $esperada = (string) $propia->huella_arranque;
            if (self::marca($propia) === 'demo') {
                // Nació de la demo pero ya no se omite: el establecimiento dejó de ser demo o tiene otra cadena real.
                $r['roturas'][] = ['cadena' => $clave, 'id' => null, 'tipo' => 'demo_indebida'];
            }
            $cuadra = $propia->arranque_despues_de_id === $global->arranque_despues_de_id
                && $propia->renglones_previos === $global->renglones_previos
                && (string) $propia->getRawOriginal('arrancada_at') === $fecha
                && self::marca($propia) !== null;
            if (! $cuadra) {
                $r['roturas'][] = ['cadena' => $clave, 'id' => null, 'tipo' => 'arranque_alterado'];
            }
        }

        $seqEsperado = 1;
        $ultimo = null;
        // Fechas: ningún renglón sellado puede estar en el futuro, ni ser más viejo que el más reciente anterior de su
        // cadena por más de N + holgura. Es lo que garantiza el sellador (sella en orden y solo lo de los últimos N
        // minutos); exigir orden estricto daría falsos avisos, porque el id se asigna al insertar y no al confirmar.
        $fechaMax = null;
        $futuro = now()->addMinutes(self::FUTURO_TOLERADO_MINUTOS)->getTimestamp();
        $holgura = (self::SELLAR_HASTA_MINUTOS + self::FUTURO_TOLERADO_MINUTOS) * 60;
        DB::table($tabla)->where('chain_org_id', $org)->whereNotNull('chain_seq')
            ->select(array_merge(['id', 'chain_seq', 'prev_hash', 'chain_hash'], self::COLUMNAS[$tabla]))
            ->chunkById($tabla === 'consultation_versions' ? 100 : 1000, function ($renglones) use (&$r, &$esperada, &$seqEsperado, &$ultimo, &$fechaMax, $futuro, $holgura, $tabla, $org, $clave, $maxRoturas) {
                foreach ($renglones as $x) {
                    $r['sellados']++;
                    $seq = (int) $x->chain_seq;
                    if ($seq !== $seqEsperado) {
                        $r['roturas'][] = ['cadena' => $clave, 'id' => (int) $x->id, 'tipo' => 'hueco'];
                    }
                    if (! hash_equals((string) $x->chain_hash, self::huella($tabla, $org, $seq, $x->prev_hash, (array) $x))) {
                        $r['roturas'][] = ['cadena' => $clave, 'id' => (int) $x->id, 'tipo' => 'alterado'];
                    }
                    if (! hash_equals($esperada, (string) $x->prev_hash)) {
                        $r['roturas'][] = ['cadena' => $clave, 'id' => (int) $x->id, 'tipo' => 'eslabon'];
                    }
                    $fecha = $x->created_at !== null ? strtotime((string) $x->created_at) : false;
                    if ($fecha !== false) {
                        if ($fecha > $futuro) {
                            $r['roturas'][] = ['cadena' => $clave, 'id' => (int) $x->id, 'tipo' => 'fecha_futura'];
                        } else {
                            if ($fechaMax !== null && $fecha < $fechaMax - $holgura) {
                                $r['roturas'][] = ['cadena' => $clave, 'id' => (int) $x->id, 'tipo' => 'fecha_decreciente'];
                            }
                            $fechaMax = max($fechaMax ?? $fecha, $fecha);
                        }
                    }
                    $esperada = (string) $x->chain_hash;
                    $seqEsperado = $seq + 1;
                    $ultimo = ['id' => (int) $x->id, 'seq' => $seq, 'huella' => $esperada];
                    if (count($r['roturas']) >= $maxRoturas) {
                        return false;
                    }
                }
            }, 'chain_seq');

        $r['anclas'][$clave] = $ultimo;
        if ($ultimo === null && $propia) {
            $r['roturas'][] = ['cadena' => $clave, 'id' => null, 'tipo' => 'cadena_vacia'];
        }
    }

    /** Arranque global de la tabla (lo crea la migración; si faltara, se crea aquí con lo que hay ahora). */
    private static function arranque(string $tabla): array
    {
        if (isset(self::$arranques[$tabla])) {
            return self::$arranques[$tabla];
        }
        $g = BitacoraCadena::query()->find($tabla);
        if (! $g) {
            $hastaId = (int) DB::table($tabla)->max('id');
            $previos = self::contarPrevios($tabla, $hastaId);
            $fecha = now()->format('Y-m-d H:i:s');
            DB::table('bitacora_cadenas')->insertOrIgnore(['cadena' => $tabla, 'arranque_despues_de_id' => $hastaId,
                'renglones_previos' => $previos, 'huella_arranque' => self::huellaDeArranque($tabla, $hastaId, $previos, $fecha), 'arrancada_at' => $fecha]);
            $g = BitacoraCadena::query()->findOrFail($tabla);
        }

        return self::$arranques[$tabla] = ['despues_de_id' => $g->arranque_despues_de_id, 'previos' => $g->renglones_previos,
            'fecha' => (string) $g->getRawOriginal('arrancada_at'), 'huella' => (string) $g->huella_arranque];
    }

    /**
     * Candado de la cadena de un establecimiento; null si otro proceso lo tiene y no se espera, o si falta y no hay nada
     * que sellar (`$haySellables`). La crea si falta y hay algo que sellar.
     */
    private static function candado(string $tabla, int $org, bool $esperar, \Closure $haySellables): ?BitacoraCadena
    {
        $clave = "{$tabla}:{$org}";
        $tomar = function () use ($clave, $esperar) {
            $q = BitacoraCadena::query()->whereKey($clave);
            if ($esperar || self::$sinSkipLocked) {
                return $q->lockForUpdate()->first();
            }
            try {
                return $q->lock('for update skip locked')->first();
            } catch (QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1064) {
                    throw $e;
                }
                self::$sinSkipLocked = true; // motor sin SKIP LOCKED: se espera (el sello es corto)

                return BitacoraCadena::query()->whereKey($clave)->lockForUpdate()->first();
            }
        };

        $c = $tomar();
        if ($c !== null) {
            return $c;
        }
        if (BitacoraCadena::query()->whereKey($clave)->exists()) {
            return null; // existe y la tiene otro proceso
        }
        if (! $haySellables()) {
            return null;
        }
        $a = self::arranque($tabla);
        // Nace de la demo solo si hoy lo es y ninguna otra cadena del establecimiento nació real (o está alterada).
        $demo = self::esOrganizacionDemo($org) && array_filter(self::marcasDe($org), fn ($m) => $m !== 'demo') === [];
        DB::table('bitacora_cadenas')->insertOrIgnore(['cadena' => $clave, 'arranque_despues_de_id' => $a['despues_de_id'],
            'renglones_previos' => $a['previos'], 'huella_arranque' => self::huellaDeArranque($clave, $a['despues_de_id'], $a['previos'], $a['fecha'], $demo),
            'arrancada_at' => $a['fecha']]);

        return $tomar();
    }

    /** Renglones que escribió el código anterior (sin cadena): se les asigna la de su establecimiento para sellarlos. */
    private static function asignarCadenaASinCadena(string $tabla, int $despuesDeId): void
    {
        $sinCadena = DB::table($tabla)->whereNull('chain_seq')->where('id', '>', $despuesDeId)->whereNull('chain_org_id')
            ->limit(5000)->get(['id', $tabla === 'consultation_versions' ? 'consultation_id' : 'organization_id']);
        foreach ($sinCadena as $x) {
            $org = $tabla === 'consultation_versions'
                ? DB::table('consultations')->where('id', $x->consultation_id)->value('organization_id')
                : $x->organization_id;
            DB::table($tabla)->where('id', $x->id)->whereNull('chain_org_id')->whereNull('chain_seq')
                ->update(['chain_org_id' => max(0, (int) $org)]);
        }
    }

    private static function fecharSiFalta(Model $renglon, string $tabla): void
    {
        $ahora = $renglon->freshTimestampString();
        foreach (['created_at', 'updated_at'] as $columna) {
            if (in_array($columna, self::COLUMNAS[$tabla], true) && ($renglon->getAttributes()[$columna] ?? null) === null) {
                $renglon->setAttribute($columna, $ahora);
            }
        }
    }

    /** Mensaje de error sin el SQL: el de QueryException trae los valores, que en una versión son la consulta entera. */
    public static function mensaje(\Throwable $e): string
    {
        $m = $e instanceof QueryException && $e->getPrevious() ? $e->getPrevious()->getMessage() : $e->getMessage();

        return get_class($e).': '.mb_substr($m, 0, 300);
    }
}
