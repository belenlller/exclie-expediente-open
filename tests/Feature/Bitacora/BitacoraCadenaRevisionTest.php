<?php

namespace Tests\Feature\Bitacora;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Models\AuditLog;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Arreglos de la segunda revisión de la cadena de huellas (29-nov-2026): lo que la verificación dejaba pasar como
 * «íntegra». Cada prueba arma la manipulación directo en la base, como lo haría alguien con acceso a ella. Datos
 * ficticios.
 */
class BitacoraCadenaRevisionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->org = Organization::create(['name' => 'Org', 'slug' => 'consultorio-revision-'.uniqid(), 'status' => 'active']);
        $this->doctor = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true]);
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
    }

    private function peticion(): Request
    {
        $r = Request::create('/prueba', 'GET', server: ['REMOTE_ADDR' => '10.0.0.7', 'HTTP_USER_AGENT' => 'Navegador de prueba']);
        $r->setUserResolver(fn () => $this->doctor);

        return $r;
    }

    /** @return list<int> */
    private function escribirAcciones(int $n, ?Patient $p = null): array
    {
        $antes = (int) AuditLog::max('id');
        for ($i = 0; $i < $n; $i++) {
            ClinicalAuditLogger::log('patient.updated', $p ?? $this->patient, $this->peticion(), ['campos' => ['first_name']]);
        }

        return AuditLog::where('id', '>', $antes)->orderBy('id')->pluck('id')->all();
    }

    private function roturas(string $tabla): array
    {
        return collect(CadenaDeHuellas::verificar($tabla)['roturas'])->map(fn ($r) => [$r['id'], $r['tipo']])->all();
    }

    private function accionCruda(array $cambios = []): int
    {
        return DB::table('audit_logs')->insertGetId(array_merge([
            'organization_id' => $this->org->id, 'actor_user_id' => $this->doctor->id, 'action' => 'patient.updated',
            'entity_type' => 'Patient', 'entity_id' => $this->patient->id, 'created_at' => now()->format('Y-m-d H:i:s'),
        ], $cambios));
    }

    private function demoCompartida(): Organization
    {
        return Organization::create(['name' => 'Exclie Demo', 'slug' => (string) config('demo.org_slug'), 'status' => 'active']);
    }

    // Punto 1: la cadena de un renglón debe ser la de su establecimiento.

    public function test_un_renglon_de_un_establecimiento_real_metido_en_la_cadena_de_la_demo_es_rotura(): void
    {
        $demo = $this->demoCompartida();
        $this->escribirAcciones(1);
        $this->escribirAcciones(1, Patient::factory()->create(['organization_id' => $demo->id, 'created_by_user_id' => $this->doctor->id]));

        $falso = $this->accionCruda(['chain_org_id' => $demo->id]);
        $this->artisan('exclie:bitacora:sellar')->assertSuccessful();
        $this->assertNotNull(DB::table('audit_logs')->where('id', $falso)->value('chain_seq'), 'El sellador lo selló en la cadena de la demo.');

        $this->assertContains([$falso, 'cadena_ajena'], $this->roturas('audit_logs'));
        $this->artisan('exclie:bitacora:verificar', ['--tabla' => ['audit_logs']])
            ->expectsOutputToContain("id {$falso}: cadena_ajena")
            ->assertExitCode(1);
    }

    public function test_una_cadena_sin_renglon_de_arranque_es_rotura_aunque_su_establecimiento_no_exista(): void
    {
        // patient_record_views no tiene llave foránea a organizations: el establecimiento puede no existir.
        $org = 987655;
        $fila = ['patient_id' => $this->patient->id, 'user_id' => $this->doctor->id, 'organization_id' => $org, 'action' => 'view_expediente',
            'route' => null, 'ip' => null, 'user_agent' => null, 'via' => null, 'tool' => null, 'created_at' => now()->format('Y-m-d H:i:s')];
        $huella = CadenaDeHuellas::huella('patient_record_views', $org, 1, 'inventada', $fila);
        DB::table('patient_record_views')->insert($fila + ['chain_org_id' => $org, 'chain_seq' => 1, 'prev_hash' => 'inventada', 'chain_hash' => $huella]);

        $this->assertContains([null, 'sin_arranque'], $this->roturas('patient_record_views'));
    }

    public function test_una_version_de_una_consulta_real_en_la_cadena_de_la_demo_es_rotura(): void
    {
        $demo = $this->demoCompartida();
        $c = Consultation::withoutGlobalScopes()->create(array_merge(Consultation::factory()->raw(), [
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id,
        ]));
        $ahora = now()->format('Y-m-d H:i:s');
        $falsa = DB::table('consultation_versions')->insertGetId(['consultation_id' => $c->id, 'version' => 1, 'snapshot' => '{}',
            'edited_by_user_id' => $this->doctor->id, 'created_at' => $ahora, 'updated_at' => $ahora, 'chain_org_id' => $demo->id]);
        $this->artisan('exclie:bitacora:sellar')->assertSuccessful();

        $this->assertContains([$falsa, 'cadena_ajena'], $this->roturas('consultation_versions'));
    }

    public function test_los_renglones_bien_asignados_no_son_rotura(): void
    {
        $otra = Organization::create(['name' => 'Otra', 'slug' => 'consultorio-otra-'.uniqid(), 'status' => 'active']);
        $this->escribirAcciones(2);
        $this->escribirAcciones(2, Patient::factory()->create(['organization_id' => $otra->id, 'created_by_user_id' => $this->doctor->id]));
        $this->accionCruda(['organization_id' => null]); // lo que escribe el código anterior: sin cadena
        $this->artisan('exclie:bitacora:sellar')->assertSuccessful();

        $this->assertSame([], $this->roturas('audit_logs'));
    }

    // Punto 2: la condición de demo se fija cuando nace la cadena y no se activa después.

    private function volverDemo(Organization $org): void
    {
        DB::table('organizations')->where('id', $org->id)->update(['slug' => 'demo-'.uniqid()]);
        DB::table('demo_sessions')->insert(['role' => 'medico', 'organization_id' => $org->id, 'expires_at' => now()->addHour(),
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_volver_demo_un_establecimiento_real_no_omite_su_cadena(): void
    {
        $ids = $this->escribirAcciones(3);
        $this->volverDemo($this->org);
        $this->assertTrue(CadenaDeHuellas::esOrganizacionDemo($this->org->id));
        DB::table('audit_logs')->where('id', $ids[1])->update(['actor_user_id' => null]);

        $r = CadenaDeHuellas::verificar('audit_logs');
        $this->assertSame(0, $r['omitidas']);
        $this->assertContains([$ids[1], 'alterado'], collect($r['roturas'])->map(fn ($x) => [$x['id'], $x['tipo']])->all());
    }

    public function test_una_cadena_nueva_de_un_establecimiento_que_ya_tiene_cadena_real_no_nace_demo(): void
    {
        $this->escribirAcciones(1);
        $this->volverDemo($this->org);
        \App\Domain\Clinical\Services\PatientAccessLogger::log($this->patient, 'view_expediente', $this->peticion());
        $vista = (int) DB::table('patient_record_views')->max('id');
        DB::table('patient_record_views')->where('id', $vista)->update(['action' => 'otra']);

        $r = CadenaDeHuellas::verificar('patient_record_views');
        $this->assertSame(0, $r['omitidas']);
        $this->assertContains([$vista, 'alterado'], collect($r['roturas'])->map(fn ($x) => [$x['id'], $x['tipo']])->all());
    }

    public function test_un_renglon_sin_establecimiento_en_una_cadena_inventada_es_rotura(): void
    {
        $this->escribirAcciones(1);
        $falso = $this->accionCruda(['organization_id' => null, 'chain_org_id' => 987654]);
        $this->artisan('exclie:bitacora:sellar')->assertSuccessful();

        $this->assertContains([$falso, 'cadena_ajena'], $this->roturas('audit_logs'));
    }

    public function test_la_cadena_que_nacio_demo_y_deja_de_serlo_se_revisa_y_avisa(): void
    {
        $demo = Organization::create(['name' => 'Consultorio Demo X', 'slug' => 'demo-'.uniqid(), 'status' => 'active']);
        DB::table('demo_sessions')->insert(['role' => 'medico', 'organization_id' => $demo->id, 'expires_at' => now()->addHour(),
            'created_at' => now(), 'updated_at' => now()]);
        $this->escribirAcciones(2, Patient::factory()->create(['organization_id' => $demo->id, 'created_by_user_id' => $this->doctor->id]));
        $this->assertSame(1, CadenaDeHuellas::verificar('audit_logs')['omitidas']);

        DB::table('organizations')->where('id', $demo->id)->update(['slug' => 'consultorio-real-'.uniqid()]);

        $r = CadenaDeHuellas::verificar('audit_logs');
        $this->assertSame(0, $r['omitidas']);
        $this->assertContains([null, 'demo_indebida'], collect($r['roturas'])->map(fn ($x) => [$x['id'], $x['tipo']])->all());
    }

    // Punto 3: borrar renglones anteriores al arranque o vaciar una cadena es rotura.

    /** Vuelve a arrancar las tres cadenas con lo que hay ahora, con la misma migración que corre el despliegue. */
    private function rearrancar(): void
    {
        DB::table('bitacora_cadenas')->delete();
        $migracion = require base_path('database/migrations/2026_11_29_090300_create_bitacora_cadenas_table.php');
        $migracion->up();
        CadenaDeHuellas::olvidarArranques();
    }

    private function vista(Patient $p, array $cambios = []): int
    {
        return DB::table('patient_record_views')->insertGetId(array_merge(['patient_id' => $p->id, 'user_id' => $this->doctor->id,
            'organization_id' => $p->organization_id, 'action' => 'view_expediente', 'created_at' => now()->format('Y-m-d H:i:s')], $cambios));
    }

    public function test_la_migracion_cuenta_los_previos_igual_que_la_verificacion(): void
    {
        $demo = $this->demoCompartida();
        $pDemo = Patient::factory()->create(['organization_id' => $demo->id, 'created_by_user_id' => $this->doctor->id]);
        $this->accionCruda();
        $this->vista($this->patient);
        $this->vista($pDemo);
        $this->rearrancar();

        foreach (array_keys(CadenaDeHuellas::COLUMNAS) as $tabla) {
            $a = \App\Models\BitacoraCadena::findOrFail($tabla);
            $this->assertSame(CadenaDeHuellas::contarPrevios($tabla, $a->arranque_despues_de_id), $a->renglones_previos, $tabla);
        }
        $this->assertSame(DB::table('patient_record_views')->where('organization_id', '<>', $demo->id)->count(),
            \App\Models\BitacoraCadena::findOrFail('patient_record_views')->renglones_previos, 'La lectura de la demo no cuenta en los previos.');
    }

    public function test_borrar_un_renglon_anterior_al_arranque_es_rotura(): void
    {
        $previos = [$this->accionCruda(), $this->accionCruda(), $this->accionCruda()];
        $this->rearrancar();
        $this->escribirAcciones(1);
        $this->assertSame([], $this->roturas('audit_logs'));

        DB::table('audit_logs')->where('id', $previos[1])->delete();

        $this->assertContains([null, 'previos_cambiados'], $this->roturas('audit_logs'));
        $this->artisan('exclie:bitacora:verificar', ['--tabla' => ['audit_logs']])
            ->expectsOutputToContain('previos_cambiados')
            ->assertExitCode(1);
    }

    public function test_la_limpieza_de_la_demo_puede_llevarse_sus_previos_pero_no_los_reales(): void
    {
        $demo = $this->demoCompartida();
        $pDemo = Patient::factory()->create(['organization_id' => $demo->id, 'created_by_user_id' => $this->doctor->id]);
        $real = $this->vista($this->patient);
        $this->vista($pDemo);
        $this->vista($pDemo);
        $this->rearrancar();

        DB::table('patient_record_views')->where('patient_id', $pDemo->id)->delete(); // lo que hace la cascada de la limpieza
        $this->assertSame([], $this->roturas('patient_record_views'));

        DB::table('patient_record_views')->where('id', $real)->delete();
        $this->assertContains([null, 'previos_cambiados'], $this->roturas('patient_record_views'));
    }

    public function test_borrar_todos_los_renglones_de_una_cadena_es_rotura(): void
    {
        $otra = Organization::create(['name' => 'Otra', 'slug' => 'consultorio-otra-'.uniqid(), 'status' => 'active']);
        $this->escribirAcciones(2);
        $this->escribirAcciones(2, Patient::factory()->create(['organization_id' => $otra->id, 'created_by_user_id' => $this->doctor->id]));
        $this->assertSame([], $this->roturas('audit_logs'));

        DB::table('audit_logs')->where('chain_org_id', $otra->id)->delete();

        $this->assertContains([null, 'cadena_vacia'], $this->roturas('audit_logs'));
        $this->artisan('exclie:bitacora:verificar', ['--tabla' => ['audit_logs']])
            ->expectsOutputToContain("ROTA en audit_logs:{$otra->id} arranque: cadena_vacia")
            ->assertExitCode(1);
    }

    // Punto 4: lo que llega con fecha vieja (o futura) no se sella, y las fechas no retroceden dentro de una cadena.

    public function test_el_sellador_no_sella_un_renglon_metido_con_fecha_vieja_y_la_verificacion_lo_marca(): void
    {
        $this->escribirAcciones(1);
        $viejo = $this->accionCruda(['chain_org_id' => $this->org->id, 'created_at' => now()->subHours(2)->format('Y-m-d H:i:s')]);
        $otra = Organization::create(['name' => 'Otra', 'slug' => 'consultorio-otra-'.uniqid(), 'status' => 'active']);
        $soloViejo = $this->accionCruda(['organization_id' => $otra->id, 'chain_org_id' => $otra->id,
            'created_at' => now()->subHours(2)->format('Y-m-d H:i:s')]);

        $this->artisan('exclie:bitacora:sellar')->assertSuccessful();

        $this->assertNull(DB::table('audit_logs')->where('id', $viejo)->value('chain_seq'));
        $this->assertNull(DB::table('audit_logs')->where('id', $soloViejo)->value('chain_seq'));
        $this->assertNull(\App\Models\BitacoraCadena::find('audit_logs:'.$otra->id), 'Sin nada que sellar no nace la cadena.');
        $roturas = $this->roturas('audit_logs');
        $this->assertContains([$viejo, 'sin_sello'], $roturas);
        $this->assertContains([$soloViejo, 'sin_sello'], $roturas);
        $this->assertNotContains([null, 'cadena_vacia'], $roturas);
    }

    public function test_un_renglon_con_fecha_futura_no_se_sella_y_es_rotura(): void
    {
        $this->escribirAcciones(1);
        $futuro = $this->accionCruda(['chain_org_id' => $this->org->id, 'created_at' => now()->addDay()->format('Y-m-d H:i:s')]);
        $this->artisan('exclie:bitacora:sellar')->assertSuccessful();

        $this->assertNull(DB::table('audit_logs')->where('id', $futuro)->value('chain_seq'));
        $this->assertContains([$futuro, 'fecha_futura'], $this->roturas('audit_logs'));
    }

    public function test_un_renglon_sellado_a_mano_con_fecha_anterior_a_la_cadena_es_rotura(): void
    {
        $this->escribirAcciones(2);
        $cabeza = DB::table('audit_logs')->where('chain_org_id', $this->org->id)->orderByDesc('chain_seq')->first();
        $fila = ['organization_id' => $this->org->id, 'actor_user_id' => $this->doctor->id, 'action' => 'patient.updated',
            'entity_type' => 'Patient', 'entity_id' => $this->patient->id, 'ip_address' => null, 'user_agent' => null, 'context' => null,
            'created_at' => now()->subDays(3)->format('Y-m-d H:i:s')];
        $seq = (int) $cabeza->chain_seq + 1;
        $id = DB::table('audit_logs')->insertGetId($fila + ['chain_org_id' => $this->org->id, 'chain_seq' => $seq,
            'prev_hash' => $cabeza->chain_hash, 'chain_hash' => CadenaDeHuellas::huella('audit_logs', $this->org->id, $seq, $cabeza->chain_hash, $fila)]);

        $this->assertSame([[$id, 'fecha_decreciente']], $this->roturas('audit_logs'));
    }

    public function test_lo_que_escribio_el_codigo_anterior_hace_unos_minutos_si_se_sella(): void
    {
        $this->escribirAcciones(1);
        $id = $this->accionCruda(['created_at' => now()->subMinutes(5)->format('Y-m-d H:i:s')]); // sin cadena: código anterior
        $this->artisan('exclie:bitacora:sellar')->assertSuccessful();

        $this->assertNotNull(DB::table('audit_logs')->where('id', $id)->value('chain_seq'));
        $this->assertSame([], $this->roturas('audit_logs'));
    }

    // Tanda: muchos renglones seguidos se sellan una vez por cadena al terminar (la copia completa).

    public function test_en_una_tanda_los_sellos_se_juntan_al_terminar(): void
    {
        $antes = (int) AuditLog::max('id');
        CadenaDeHuellas::enTanda(function () use ($antes) {
            $this->escribirAcciones(3);
            $this->assertSame(3, DB::table('audit_logs')->where('id', '>', $antes)->whereNull('chain_seq')->count(), 'Dentro de la tanda no se sella.');
        });

        $this->assertSame([1, 2, 3], DB::table('audit_logs')->where('id', '>', $antes)->orderBy('id')->pluck('chain_seq')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([], $this->roturas('audit_logs'));
    }
}
