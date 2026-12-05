<?php

namespace Tests\Feature\Bitacora;

use App\Domain\Clinical\Actions\RecordConsultationVersionAction;
use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Domain\Clinical\Services\ClinicalAuditLogger;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Models\AuditLog;
use App\Models\BitacoraCadena;
use App\Models\Consultation;
use App\Models\ConsultationVersion;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientRecordView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Tests\TestCase;

/**
 * Candado de la bitácora (NOM-024 6.6.1 y 6.6.2): se inserta sin candados, se sella después del commit en la cadena
 * de su establecimiento, y la verificación dice dónde se rompe. La aplicación no tiene cómo cambiar ni borrar un
 * renglón (el sello es lo único que se escribe después, de NULL a su huella). Datos ficticios.
 */
class BitacoraCadenaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->org = Organization::create(['name' => 'Org', 'slug' => 'consultorio-prueba-'.uniqid(), 'status' => 'active']);
        $this->doctor = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true]);
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
    }

    private function peticion(?User $quien = null): Request
    {
        $r = Request::create('/prueba', 'GET', server: ['REMOTE_ADDR' => '10.0.0.7', 'HTTP_USER_AGENT' => 'Navegador de prueba']);
        $r->setUserResolver(fn () => $quien ?? $this->doctor);

        return $r;
    }

    /** @return list<int> ids de los renglones nuevos */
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

    public function test_cada_renglon_se_sella_con_su_numero_y_la_huella_del_anterior(): void
    {
        $ids = $this->escribirAcciones(3);

        $r = DB::table('audit_logs')->whereIn('id', $ids)->orderBy('id')->get();
        $this->assertSame([(int) $this->org->id], $r->pluck('chain_org_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame([1, 2, 3], $r->pluck('chain_seq')->map(fn ($v) => (int) $v)->all());
        $this->assertSame($r[0]->chain_hash, $r[1]->prev_hash);
        $this->assertSame($r[1]->chain_hash, $r[2]->prev_hash);
        $this->assertSame(BitacoraCadena::findOrFail('audit_logs:'.$this->org->id)->huella_arranque, $r[0]->prev_hash);
        $this->assertSame([], $this->roturas('audit_logs'));
        $this->artisan('exclie:bitacora:verificar', ['--tabla' => ['audit_logs']])->assertExitCode(0);
    }

    public function test_cada_establecimiento_tiene_su_cadena(): void
    {
        $otra = Organization::create(['name' => 'Otra', 'slug' => 'consultorio-otra-'.uniqid(), 'status' => 'active']);
        $pOtra = Patient::factory()->create(['organization_id' => $otra->id, 'created_by_user_id' => $this->doctor->id]);

        $a = $this->escribirAcciones(2);
        $b = $this->escribirAcciones(2, $pOtra);

        $this->assertSame([1, 2], DB::table('audit_logs')->whereIn('id', $a)->orderBy('id')->pluck('chain_seq')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([1, 2], DB::table('audit_logs')->whereIn('id', $b)->orderBy('id')->pluck('chain_seq')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([], $this->roturas('audit_logs'));
    }

    public function test_el_arranque_de_la_migracion_cuadra_con_la_formula_de_la_aplicacion(): void
    {
        foreach (array_keys(CadenaDeHuellas::COLUMNAS) as $tabla) {
            $a = BitacoraCadena::findOrFail($tabla);
            $this->assertSame(
                CadenaDeHuellas::huellaDeArranque($tabla, $a->arranque_despues_de_id, $a->renglones_previos, $a->getRawOriginal('arrancada_at')),
                $a->huella_arranque, $tabla);
        }
    }

    public function test_alterar_un_renglon_rompe_la_verificacion_en_ese_renglon(): void
    {
        $ids = $this->escribirAcciones(4);
        DB::table('audit_logs')->where('id', $ids[1])->update(['actor_user_id' => null]);

        $this->assertContains([$ids[1], 'alterado'], $this->roturas('audit_logs'));
        $this->artisan('exclie:bitacora:verificar', ['--tabla' => ['audit_logs']])
            ->expectsOutputToContain("id {$ids[1]}: alterado")
            ->assertExitCode(1);
    }

    public function test_recalcular_la_huella_del_renglon_alterado_rompe_el_eslabon_del_siguiente(): void
    {
        $ids = $this->escribirAcciones(3);
        $r = (array) DB::table('audit_logs')->where('id', $ids[1])->first();
        $r['action'] = 'patient.viewed';
        DB::table('audit_logs')->where('id', $ids[1])->update([
            'action' => 'patient.viewed',
            'chain_hash' => CadenaDeHuellas::huella('audit_logs', (int) $r['chain_org_id'], (int) $r['chain_seq'], $r['prev_hash'], $r),
        ]);

        $this->assertSame([[$ids[2], 'eslabon']], $this->roturas('audit_logs'));
    }

    public function test_borrar_un_renglon_deja_un_hueco_en_la_numeracion(): void
    {
        $ids = $this->escribirAcciones(4);
        DB::table('audit_logs')->where('id', $ids[2])->delete();

        $this->assertContains([$ids[3], 'hueco'], $this->roturas('audit_logs'));
        $this->artisan('exclie:bitacora:verificar', ['--tabla' => ['audit_logs']])
            ->expectsOutputToContain("id {$ids[3]}: hueco")
            ->assertExitCode(1);
    }

    public function test_quitarle_el_sello_a_un_renglon_se_nota(): void
    {
        $ids = $this->escribirAcciones(3);
        DB::table('audit_logs')->where('id', $ids[1])->update(['chain_seq' => null, 'prev_hash' => null, 'chain_hash' => null,
            'created_at' => now()->subHour()->format('Y-m-d H:i:s')]);

        $roturas = $this->roturas('audit_logs');
        $this->assertContains([$ids[2], 'hueco'], $roturas);
        $this->assertContains([$ids[1], 'sin_sello'], $roturas);
    }

    public function test_pasar_un_renglon_a_la_cadena_de_la_demo_deja_hueco_en_la_cadena_real(): void
    {
        $demo = Organization::create(['name' => 'Exclie Demo', 'slug' => (string) config('demo.org_slug'), 'status' => 'active']);
        $ids = $this->escribirAcciones(3);
        DB::table('audit_logs')->where('id', $ids[1])->update(['chain_org_id' => $demo->id]);

        $this->assertContains([$ids[2], 'hueco'], $this->roturas('audit_logs'));
    }

    public function test_alterar_el_arranque_se_nota(): void
    {
        $this->escribirAcciones(1);
        DB::table('bitacora_cadenas')->where('cadena', 'audit_logs')->update(['renglones_previos' => 999]);

        $this->assertContains([null, 'arranque_alterado'], $this->roturas('audit_logs'));
    }

    public function test_un_pendiente_reciente_no_es_rotura_y_uno_viejo_si(): void
    {
        $base = ['organization_id' => $this->org->id, 'actor_user_id' => $this->doctor->id, 'action' => 'patient.updated',
            'entity_type' => 'Patient', 'entity_id' => $this->patient->id, 'chain_org_id' => $this->org->id];
        $reciente = DB::table('audit_logs')->insertGetId($base + ['created_at' => now()->format('Y-m-d H:i:s')]);
        $viejo = DB::table('audit_logs')->insertGetId($base + ['created_at' => now()->subMinutes(30)->format('Y-m-d H:i:s')]);
        $sinCadena = DB::table('audit_logs')->insertGetId(array_merge($base, ['chain_org_id' => null, 'created_at' => now()->subMinutes(30)->format('Y-m-d H:i:s')]));
        $sinCadenaReciente = DB::table('audit_logs')->insertGetId(array_merge($base, ['chain_org_id' => null, 'created_at' => now()->subMinutes(5)->format('Y-m-d H:i:s')]));

        $r = CadenaDeHuellas::verificar('audit_logs');
        $tipos = collect($r['roturas'])->map(fn ($x) => [$x['id'], $x['tipo']])->all();
        $this->assertSame(2, $r['pendientes_recientes']);
        $this->assertNotContains([$reciente, 'sin_sello'], $tipos);
        $this->assertContains([$viejo, 'sin_sello'], $tipos);
        $this->assertContains([$sinCadena, 'sin_sello'], $tipos);

        // El sellador programado asigna su cadena a lo que escribió el código anterior y sella lo reciente; lo que pasó
        // de CadenaDeHuellas::SELLAR_HASTA_MINUTOS sin sello ya no se sella y sigue siendo rotura.
        $this->artisan('exclie:bitacora:sellar')->assertSuccessful();
        $this->assertSame((int) $this->org->id, (int) DB::table('audit_logs')->where('id', $sinCadena)->value('chain_org_id'));
        $this->assertNotNull(DB::table('audit_logs')->where('id', $sinCadenaReciente)->value('chain_seq'));
        $this->assertSame([[$viejo, 'sin_sello'], [$sinCadena, 'sin_sello']], $this->roturas('audit_logs'));
    }

    public function test_las_lecturas_y_las_versiones_tambien_se_sellan_y_verifican(): void
    {
        PatientAccessLogger::log($this->patient, 'view_expediente', $this->peticion());
        PatientAccessLogger::log($this->patient, 'view_panel', $this->peticion(), PatientAccessLogger::VIA_MCP, 'get-patient-profile');

        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id]);
        $this->actingAs($this->doctor);
        DB::transaction(fn () => app(RecordConsultationVersionAction::class)->execute($c, 'Corrección'));
        DB::transaction(fn () => app(RecordConsultationVersionAction::class)->execute($c->refresh()));

        $vistas = PatientRecordView::where('patient_id', $this->patient->id)->orderBy('id')->get();
        $this->assertCount(2, $vistas);
        $this->assertSame(['mcp', 'get-patient-profile'], [$vistas[1]->via, $vistas[1]->tool]);
        $this->assertNotNull(DB::table('patient_record_views')->where('id', $vistas[1]->id)->value('chain_hash'));
        $this->assertSame([1, 2], ConsultationVersion::where('consultation_id', $c->id)->orderBy('id')->pluck('version')->all());
        $this->assertSame(0, DB::table('consultation_versions')->where('consultation_id', $c->id)->whereNull('chain_seq')->count());
        $this->assertSame([], $this->roturas('patient_record_views'));
        $this->assertSame([], $this->roturas('consultation_versions'));

        $ultima = ConsultationVersion::where('consultation_id', $c->id)->orderByDesc('id')->value('id');
        DB::table('consultation_versions')->where('id', $ultima)->update(['snapshot' => '{"plan":"otro"}']);
        $this->assertSame([[$ultima, 'alterado']], $this->roturas('consultation_versions'));
    }

    public function test_una_version_revertida_no_deja_hueco_en_la_cadena(): void
    {
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id]);
        $this->actingAs($this->doctor);

        try {
            DB::transaction(function () use ($c) {
                app(RecordConsultationVersionAction::class)->execute($c);
                throw new \RuntimeException('falla después de versionar');
            });
        } catch (\RuntimeException) {
        }
        DB::transaction(fn () => app(RecordConsultationVersionAction::class)->execute($c));

        $this->assertSame(1, ConsultationVersion::where('consultation_id', $c->id)->count());
        $this->assertSame([], $this->roturas('consultation_versions'));
    }

    public function test_una_bitacora_escrita_dentro_de_una_transaccion_que_se_revierte_no_queda(): void
    {
        $antes = AuditLog::count();
        try {
            DB::transaction(function () {
                ClinicalAuditLogger::log('patient.updated', $this->patient, $this->peticion());
                throw new \RuntimeException('se revierte');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame($antes, AuditLog::count());
    }

    public function test_las_cadenas_de_la_demo_no_se_verifican_y_borrarla_no_rompe_las_reales(): void
    {
        $demo = Organization::create(['name' => 'Consultorio Demo X', 'slug' => 'demo-'.uniqid(), 'status' => 'active']);
        DB::table('demo_sessions')->insert(['role' => 'medico', 'organization_id' => $demo->id, 'expires_at' => now()->addHour(),
            'created_at' => now(), 'updated_at' => now()]);
        $pDemo = Patient::factory()->create(['organization_id' => $demo->id, 'created_by_user_id' => $this->doctor->id]);

        $this->escribirAcciones(1);
        PatientAccessLogger::log($pDemo, 'view_expediente', $this->peticion());
        PatientAccessLogger::log($pDemo, 'view_panel', $this->peticion());
        $this->escribirAcciones(1);

        // La limpieza de la demo borra en duro: la cascada se lleva el primer renglón de su cadena.
        DB::table('patient_record_views')->where('patient_id', $pDemo->id)->orderBy('id')->limit(1)->delete();

        $r = CadenaDeHuellas::verificar('patient_record_views');
        $this->assertSame([], $r['roturas']);
        $this->assertGreaterThanOrEqual(1, $r['omitidas']);
        $this->assertSame([], $this->roturas('audit_logs'));
    }

    public function test_solo_la_cuenta_demo_y_los_sandboxes_con_sesion_son_demo(): void
    {
        $compartida = Organization::create(['name' => 'Exclie Demo', 'slug' => (string) config('demo.org_slug'), 'status' => 'active']);
        $prefijoSinSesion = Organization::create(['name' => 'Consultorio real', 'slug' => 'demo-sin-sesion-'.uniqid(), 'status' => 'active']);

        $this->assertTrue(CadenaDeHuellas::esOrganizacionDemo($compartida->id));
        $this->assertFalse(CadenaDeHuellas::esOrganizacionDemo($prefijoSinSesion->id));
        $this->assertFalse(CadenaDeHuellas::esOrganizacionDemo($this->org->id));
        $this->assertFalse(CadenaDeHuellas::esOrganizacionDemo(0));
    }

    public function test_la_aplicacion_no_puede_editar_ni_borrar_renglones_de_bitacora(): void
    {
        $ids = $this->escribirAcciones(1);
        PatientAccessLogger::log($this->patient, 'view_expediente', $this->peticion());
        $log = AuditLog::findOrFail($ids[0]);
        $vista = PatientRecordView::where('patient_id', $this->patient->id)->firstOrFail();
        $arranque = BitacoraCadena::findOrFail('audit_logs');

        foreach ([
            'editar audit_logs' => fn () => $log->update(['action' => 'otra']),
            'borrar audit_logs' => fn () => $log->delete(),
            'editar patient_record_views' => fn () => $vista->update(['action' => 'otra']),
            'borrar patient_record_views' => fn () => $vista->delete(),
            'editar arranque' => fn () => $arranque->forceFill(['renglones_previos' => 1])->save(),
            'borrar arranque' => fn () => $arranque->delete(),
        ] as $caso => $intento) {
            try {
                $intento();
                $this->fail("Se pudo: {$caso}");
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([], $this->roturas('audit_logs'));
    }

    public function test_un_fallo_de_la_bitacora_no_tumba_la_accion_y_queda_en_el_log_del_servidor_sin_sql(): void
    {
        Log::spy();

        // Paciente inexistente: la llave foránea rechaza el renglón.
        PatientAccessLogger::log(999999999, 'view_expediente', $this->peticion());

        Log::shouldHaveReceived('error')->withArgs(fn ($m, $ctx) => str_contains($m, 'PatientAccessLogger')
            && (int) $ctx['patient_id'] === 999999999 && ! str_contains(json_encode($ctx), 'insert into'))->once();
        $this->assertSame(0, PatientRecordView::where('patient_id', 999999999)->count());
    }

    public function test_el_registro_no_copia_el_contenido_clinico(): void
    {
        ClinicalAuditLogger::log('patient.updated', $this->patient, $this->peticion(), ['campos' => ['allergies_text']]);

        $r = DB::table('audit_logs')->orderByDesc('id')->first();
        $this->assertSame('Patient', $r->entity_type);
        $this->assertSame($this->patient->id, (int) $r->entity_id);
        $this->assertSame(['campos' => ['allergies_text']], json_decode($r->context, true));
        $this->assertStringNotContainsString((string) $this->patient->first_name, (string) $r->context);
    }
}
