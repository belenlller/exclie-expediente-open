<?php

namespace Tests\Feature\Dashboard;

use App\Domain\Clinical\Services\DashboardIndicatorsService;
use App\Models\Appointment;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\DoctorTeamMember;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Tablero de inicio del médico (encargo del 28-nov-2026): paciente nuevo PARA EL MÉDICO, periodo que crece con la
 * historia, selector, comparación con el periodo anterior, regreso de nuevos, quién ve qué, caché, límites de día en
 * la zona del establecimiento y agenda sin una consulta por cita. Datos ficticios.
 *
 * Reloj fijo: sábado 28-nov-2026, 11:00 en Chihuahua (18:00 UTC). `consulted_at` es hora de pared del establecimiento.
 */
class TableroIndicadoresTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $otraOrg;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:00:00', 'UTC'));

        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'Asistente', 'Enfermería'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create([
            'name' => 'Consultorio ficticio', 'slug' => 'tab-'.uniqid(), 'status' => 'active', 'timezone' => 'America/Chihuahua',
        ]);
        $this->otraOrg = Organization::create([
            'name' => 'Otro consultorio ficticio', 'slug' => 'tab2-'.uniqid(), 'status' => 'active', 'timezone' => 'America/Chihuahua',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Paciente nuevo para el médico ────────────────────────────────────────────────────────────────────────────

    public function test_un_paciente_visto_antes_por_otro_medico_cuenta_como_nuevo_para_este(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $p = $this->paciente($a);

        $this->consulta($b, $p, '2026-10-02 10:00:00');
        $this->consulta($a, $p, '2026-11-25 10:00:00');
        $this->consulta($a, $p, '2026-11-27 12:00:00');

        $f = $this->indicadores($a, '7d')['figures'];

        $this->assertSame(['consultations' => 2, 'first_time' => 1, 'follow_up' => 1], $f['totals']);
        $miercoles = $f['buckets'][3]; // dom 22 … mié 25
        $this->assertSame(['label' => 'Mié', 'total' => 1, 'first_time' => 1, 'follow_up' => 0], [
            'label' => $miercoles['label'], 'total' => $miercoles['total'],
            'first_time' => $miercoles['first_time'], 'follow_up' => $miercoles['follow_up'],
        ]);
    }

    public function test_visit_kind_no_decide_si_es_nuevo_y_un_empate_a_la_misma_hora_lo_gana_el_id_menor(): void
    {
        $a = $this->medico();
        $p = $this->paciente($a);
        $q = $this->paciente($a);

        // Capturada como «primera vez», pero ya había visto al paciente: es subsecuente.
        $this->consulta($a, $p, '2026-06-01 10:00:00');
        $this->consulta($a, $p, '2026-11-24 10:00:00', ['visit_kind' => 'PRIMERA_VEZ']);
        // Dos consultas del mismo paciente con el mismo médico a la misma hora: solo una es primera vez.
        $this->consulta($a, $q, '2026-11-26 09:00:00', ['visit_kind' => 'SUBSECUENTE']);
        $this->consulta($a, $q, '2026-11-26 09:00:00', ['visit_kind' => 'SUBSECUENTE']);

        $totales = $this->indicadores($a, '7d')['figures']['totals'];

        $this->assertSame(['consultations' => 3, 'first_time' => 1, 'follow_up' => 2], $totales);
    }

    public function test_sin_medico_en_la_consulta_cuenta_para_quien_la_capturo_y_no_para_otro(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $p = $this->paciente($a);

        $this->consulta($a, $p, '2026-11-26 10:00:00', ['doctor_id' => null, 'created_by_user_id' => $a->id]);
        $this->consulta($b, $p, '2026-11-26 11:00:00', ['doctor_id' => null, 'created_by_user_id' => $b->id]);

        // Ni la de B ni la que trae el perfil de A pero es de otro establecimiento.
        $this->consulta($a, $p, '2026-11-26 12:00:00', ['organization_id' => $this->otraOrg->id]);

        $this->assertSame(1, $this->indicadores($a, '7d')['figures']['totals']['consultations']);
    }

    // ── Periodo según la historia y selector ─────────────────────────────────────────────────────────────────────

    public function test_el_periodo_sugerido_crece_con_la_primera_consulta_del_medico(): void
    {
        $casos = ['2026-11-23 10:00:00' => '7d', '2026-11-08 10:00:00' => '15d', '2026-10-15 10:00:00' => 'mes',
            '2026-07-01 10:00:00' => '3m', '2026-03-01 10:00:00' => '6m', '2025-06-01 10:00:00' => '12m'];

        foreach ($casos as $primera => $esperado) {
            $m = $this->medico();
            $this->consulta($m, $this->paciente($m), $primera);
            $this->consulta($m, $this->paciente($m), '2026-11-27 10:00:00');

            $ind = $this->indicadores($m);
            $this->assertSame($esperado, $ind['period']['selected'], "primera consulta {$primera}");
            $this->assertSame($esperado, $ind['period']['suggested']);
        }
    }

    public function test_un_medico_con_cinco_dias_solo_tiene_abierta_la_semana_y_se_le_niega_un_periodo_cerrado(): void
    {
        $m = $this->medico();
        $this->consulta($m, $this->paciente($m), '2026-11-23 10:00:00');

        $ind = $this->indicadores($m, '12m');

        $this->assertSame('7d', $ind['period']['selected']);
        $this->assertSame(5, $ind['history']['days']);
        $this->assertSame(['7d'], collect($ind['period']['options'])->where('enabled', true)->pluck('id')->all());
        $this->assertFalse($ind['figures']['comparison']['available']);
        $this->assertSame('dos semanas', $ind['figures']['comparison']['needs']);
    }

    public function test_cada_opcion_del_selector_da_sus_barras(): void
    {
        $m = $this->medico();
        $p = $this->paciente($m);
        $this->consulta($m, $p, '2025-06-01 10:00:00'); // historia de más de un año: todo abierto
        $this->consulta($m, $p, '2026-11-28 09:00:00');

        $esperado = [
            '7d' => ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'],
            '15d' => array_map('strval', range(14, 28)),
            'mes' => ['1–7 nov', '8–14 nov', '15–21 nov', '22–28 nov'],
            '3m' => ['Sep', 'Oct', 'Nov'],
            '6m' => ['Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov'],
            '12m' => ['Dic', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov'],
        ];

        foreach ($esperado as $periodo => $etiquetas) {
            $ind = $this->indicadores($m, $periodo);
            $this->assertSame($periodo, $ind['period']['selected']);
            $this->assertSame($etiquetas, array_column($ind['figures']['buckets'], 'label'), $periodo);
            $this->assertSame(1, $ind['figures']['totals']['consultations'], $periodo);
            $this->assertTrue(end($ind['figures']['buckets'])['total'] === 1, "la de hoy cae en la última barra ({$periodo})");
        }
    }

    public function test_un_periodo_desconocido_regresa_al_tablero_limpio(): void
    {
        $m = $this->medico();

        $this->actingAs($m)->get('/v2/dashboard?periodo=semana')
            ->assertRedirect(route('v2.dashboard'))
            ->assertSessionHasErrors('periodo');
    }

    // ── Comparación y regreso ────────────────────────────────────────────────────────────────────────────────────

    public function test_compara_contra_el_periodo_anterior_de_la_misma_duracion(): void
    {
        $m = $this->medico();
        $p = $this->paciente($m);
        $this->consulta($m, $p, '2026-09-01 10:00:00');

        // 7 días anteriores: del 15 al 21 de noviembre.
        $this->consulta($m, $p, '2026-11-15 00:00:00');
        $this->consulta($m, $p, '2026-11-21 23:59:59');
        // Actuales: del 22 al 28.
        foreach (['2026-11-22 00:00:00', '2026-11-24 10:00:00', '2026-11-26 10:00:00', '2026-11-28 10:00:00'] as $c) {
            $this->consulta($m, $p, $c);
        }

        $cmp = $this->indicadores($m, '7d')['figures']['comparison'];
        $this->assertTrue($cmp['available']);
        $this->assertSame(2, $cmp['previous_total']);
        $this->assertSame(100, $cmp['delta_pct']);

        // «Este mes» contra el mismo tramo de octubre (1 al 28): la del 30 de octubre no entra en ninguno.
        $this->consulta($m, $p, '2026-10-05 10:00:00');
        $this->consulta($m, $p, '2026-10-30 10:00:00');
        $mes = $this->indicadores($m, 'mes')['figures'];
        $this->assertSame('1–28 oct', $mes['comparison']['range_label']);
        $this->assertSame(1, $mes['comparison']['previous_total']);
        $this->assertSame(6, $mes['totals']['consultations']);
        $this->assertSame(500, $mes['comparison']['delta_pct']);
    }

    public function test_regreso_de_los_pacientes_nuevos_del_periodo_anterior_con_el_mismo_medico(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $antiguo = $this->paciente($a);
        $this->consulta($a, $antiguo, '2026-08-01 10:00:00');

        $volvio = $this->paciente($a);
        $noVolvio = $this->paciente($a);
        $volvioConOtro = $this->paciente($a);
        $this->consulta($a, $volvio, '2026-11-16 10:00:00');
        $this->consulta($a, $noVolvio, '2026-11-17 10:00:00');
        $this->consulta($a, $volvioConOtro, '2026-11-18 10:00:00');
        $this->consulta($a, $volvio, '2026-11-25 10:00:00');
        $this->consulta($b, $volvioConOtro, '2026-11-26 10:00:00');
        $this->consulta($a, $antiguo, '2026-11-19 10:00:00'); // subsecuente en el anterior: no es «nuevo»

        $f = $this->indicadores($a, '7d')['figures'];

        $this->assertSame(['new_previous' => 3, 'returned' => 1], $f['returning']);
        $this->assertSame(4, $f['comparison']['previous_total']);
    }

    // ── Quién ve qué ─────────────────────────────────────────────────────────────────────────────────────────────

    public function test_el_administrador_sin_perfil_de_medico_ve_el_establecimiento_y_no_otro(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $admin = $this->usuario('Administrador');
        $p = $this->paciente($a);
        $this->consulta($a, $p, '2026-11-24 10:00:00');
        $this->consulta($b, $p, '2026-11-25 10:00:00');
        $this->consulta($b, $p, '2026-11-26 10:00:00', ['organization_id' => $this->otraOrg->id]);

        $ind = $this->indicadores($admin, '7d');

        $this->assertSame('establecimiento', $ind['scope']);
        $this->assertSame(['consultations' => 2, 'first_time' => 2, 'follow_up' => 0], $ind['figures']['totals']);

        $deA = $this->indicadores($a, '7d');
        $this->assertSame('propio', $deA['scope']);
        $this->assertSame(1, $deA['figures']['totals']['consultations']);
    }

    public function test_un_administrador_con_perfil_de_medico_ve_lo_suyo(): void
    {
        $adminMedico = $this->medico('Administrador');
        $otro = $this->medico();
        $p = $this->paciente($otro);
        $this->consulta($adminMedico, $p, '2026-11-24 10:00:00');
        $this->consulta($otro, $p, '2026-11-25 10:00:00');

        $ind = $this->indicadores($adminMedico, '7d');

        $this->assertSame('propio', $ind['scope']);
        $this->assertSame(1, $ind['figures']['totals']['consultations']);
    }

    public function test_la_asistente_de_un_equipo_ve_lo_de_su_medico_principal(): void
    {
        $principal = $this->medico();
        $otro = $this->medico();
        $asistente = $this->usuario('Asistente');
        DoctorTeamMember::create([
            'organization_id' => $this->org->id, 'principal_user_id' => $principal->id, 'member_user_id' => $asistente->id,
            'status' => 'active', 'created_by_user_id' => $principal->id,
        ]);
        $p = $this->paciente($principal);
        $this->consulta($principal, $p, '2026-11-24 10:00:00');
        $this->consulta($otro, $p, '2026-11-25 10:00:00');

        $ind = $this->indicadores($asistente, '7d');

        $this->assertSame('equipo', $ind['scope']);
        $this->assertSame(1, $ind['figures']['totals']['consultations']);
    }

    public function test_sin_consultas_no_hay_cifras_y_la_pantalla_pide_la_guia(): void
    {
        $m = $this->medico();

        $ind = $this->indicadores($m);

        $this->assertNull($ind['history']);
        $this->assertNull($ind['figures']);
        $this->assertSame('7d', $ind['period']['selected']);
    }

    // ── Zona horaria ─────────────────────────────────────────────────────────────────────────────────────────────

    public function test_los_limites_de_dia_son_los_del_establecimiento_y_no_los_de_utc(): void
    {
        $m = $this->medico();
        $p = $this->paciente($m);
        $this->consulta($m, $p, '2026-10-01 10:00:00');

        // Sábado 28 a las 23:00 en Chihuahua; en UTC ya es domingo 29.
        Carbon::setTestNow(Carbon::parse('2026-11-29 05:00:00', 'UTC'));
        $this->consulta($m, $p, '2026-11-28 23:30:00'); // hoy, hora de pared
        $this->consulta($m, $p, '2026-11-22 00:00:00'); // primer minuto de la semana
        $this->consulta($m, $p, '2026-11-21 23:59:59'); // último segundo de la semana anterior
        $this->consulta($m, $p, '2026-11-29 01:00:00'); // mañana en el establecimiento: no cuenta

        $f = $this->indicadores($m, '7d')['figures'];

        $this->assertSame('2026-11-22', $f['range']['from']);
        $this->assertSame('2026-11-28', $f['range']['to']);
        $this->assertSame(2, $f['totals']['consultations']);
        $this->assertSame(1, $f['buckets'][0]['total']);
        $this->assertSame(1, $f['buckets'][6]['total']);
        $this->assertSame(1, $f['comparison']['previous_total']);
    }

    // ── Caché e invalidación ─────────────────────────────────────────────────────────────────────────────────────

    public function test_la_cache_dura_y_se_invalida_cuando_ese_medico_crea_una_consulta(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $p = $this->paciente($a);
        $this->consulta($a, $p, '2026-11-01 10:00:00');
        $c24 = $this->consulta($a, $p, '2026-11-24 10:00:00');
        $c25 = $this->consulta($a, $p, '2026-11-25 10:00:00');
        $c26 = $this->consulta($a, $p, '2026-11-26 10:00:00');
        $this->assertSame(3, $this->total($a));

        // Editar fechas no crea consultas: durante 5 minutos se sirve lo guardado en caché (prueba de que la hay).
        DB::table('consultations')->whereIn('id', [$c25->id, $c26->id])->update(['consulted_at' => '2026-10-20 10:00:00']);
        $this->assertSame(3, $this->total($a));

        // Una consulta nueva de otro médico no toca la caché de A.
        $this->consulta($b, $p, '2026-11-27 11:00:00');
        $this->assertSame(3, $this->total($a));

        // Una consulta nueva de A, por el camino que sea, sí: la cifra sale recalculada (24 y 27).
        $this->consulta($a, $p, '2026-11-27 10:00:00');
        $this->assertSame(2, $this->total($a));

        // Y a los 5 minutos la caché caduca sola.
        DB::table('consultations')->where('id', $c24->id)->update(['consulted_at' => '2026-10-21 10:00:00']);
        $this->assertSame(2, $this->total($a));
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:05:01', 'UTC'));
        $this->assertSame(1, $this->total($a));
    }

    public function test_la_cache_hace_que_la_segunda_carga_no_repita_la_consulta_agrupada(): void
    {
        $a = $this->medico();
        $p = $this->paciente($a);
        $this->consulta($a, $p, '2026-11-01 10:00:00');
        $this->consulta($a, $p, '2026-11-25 10:00:00');

        $primera = $this->consultasSqlDelServicio(fn () => $this->total($a));
        $segunda = $this->consultasSqlDelServicio(fn () => $this->total($a));

        // Sobre consultations. Sin caché: huella, primera consulta y la agrupada. Con caché: solo la huella.
        $this->assertSame([3, 1], [$primera, $segunda]);
    }

    public function test_el_establecimiento_caduca_solo_por_tiempo(): void
    {
        $a = $this->medico();
        $admin = $this->usuario('Administrador');
        $p = $this->paciente($a);
        $this->consulta($a, $p, '2026-11-01 10:00:00');
        $this->assertSame(0, $this->total($admin));

        // Una consulta nueva de cualquier médico no invalida la caché del establecimiento...
        $this->consulta($a, $p, '2026-11-27 10:00:00');
        $this->assertSame(0, $this->total($admin));
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:04:59', 'UTC'));
        $this->assertSame(0, $this->total($admin));

        // ...caduca a los 5 minutos.
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:05:01', 'UTC'));
        $this->assertSame(1, $this->total($admin));
    }

    // ── Selector de alcance de administración ────────────────────────────────────────────────────────────────────

    public function test_administracion_que_es_medico_entra_a_su_consulta_y_elige_el_establecimiento_o_un_medico(): void
    {
        $adminMedico = $this->medico('Administrador');
        $b = $this->medico();
        $deOtro = $this->medicoDe($this->otraOrg);
        $p = $this->paciente($adminMedico);
        $this->consulta($adminMedico, $p, '2026-11-24 10:00:00');
        $this->consulta($b, $p, '2026-11-25 10:00:00');
        $this->consulta($b, $p, '2026-11-26 10:00:00');
        $this->consulta($deOtro, $p, '2026-11-26 11:00:00', ['organization_id' => $this->otraOrg->id]);

        $porOmision = $this->indicadores($adminMedico, '7d');
        $this->assertSame('propio', $porOmision['scope']);
        $this->assertSame(1, $porOmision['figures']['totals']['consultations']);
        $this->assertSame('mio', $porOmision['scope_choices']['selected']);
        $this->assertSame(['mio', 'establecimiento', 'u'.$b->id], array_column($porOmision['scope_choices']['options'], 'value'));

        $establecimiento = $this->indicadores($adminMedico, '7d', 'establecimiento');
        $this->assertSame('establecimiento', $establecimiento['scope']);
        $this->assertSame(3, $establecimiento['figures']['totals']['consultations']);

        $deB = $this->indicadores($adminMedico, '7d', 'u'.$b->id);
        $this->assertSame('medico', $deB['scope']);
        $this->assertSame('u'.$b->id, $deB['scope_choices']['selected']);
        $this->assertSame(Doctor::query()->where('user_id', $b->id)->first()->name, $deB['scope_label']);
        $this->assertSame(2, $deB['figures']['totals']['consultations']);

        // Un médico de otro establecimiento, o un usuario que no es médico, no se puede pedir.
        $this->actingAs($adminMedico)->get('/v2/dashboard?alcance=u'.$deOtro->id)->assertForbidden();
        $this->actingAs($adminMedico)->get('/v2/dashboard?alcance=u'.$this->usuario('Asistente')->id)->assertForbidden();
    }

    public function test_un_medico_sin_permiso_no_puede_pedir_otro_alcance(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $p = $this->paciente($a);
        $this->consulta($b, $p, '2026-11-25 10:00:00');

        $this->actingAs($a)->get('/v2/dashboard?alcance=establecimiento')->assertForbidden();
        $this->actingAs($a)->get('/v2/dashboard?alcance=u'.$b->id)->assertForbidden();

        $mio = $this->indicadores($a, '7d', 'mio');
        $this->assertSame('propio', $mio['scope']);
        $this->assertNull($mio['scope_choices']);

        // El servicio tampoco confía en lo que le pidan: sin el permiso, se queda en lo suyo.
        $directo = app(DashboardIndicatorsService::class)
            ->forUser($a, Carbon::now('America/Chihuahua')->toImmutable(), '7d', 'u'.$b->id);
        $this->assertSame('propio', $directo['scope']);
        $this->assertNull($directo['figures']);
    }

    public function test_un_alcance_con_forma_desconocida_regresa_al_tablero_limpio(): void
    {
        $this->actingAs($this->medico('Administrador'))->get('/v2/dashboard?alcance=todo')
            ->assertRedirect(route('v2.dashboard'))
            ->assertSessionHasErrors('alcance');
    }

    public function test_administracion_sin_perfil_de_medico_no_tiene_mi_consulta(): void
    {
        $b = $this->medico();
        $admin = $this->usuario('Administrador');

        $ind = $this->indicadores($admin);

        $this->assertSame('establecimiento', $ind['scope']);
        $this->assertSame(['establecimiento', 'u'.$b->id], array_column($ind['scope_choices']['options'], 'value'));
    }

    // ── Personal sin consulta propia, saludo y consultas sin médico ──────────────────────────────────────────────

    public function test_enfermeria_sin_equipo_ve_agenda_y_pendientes_sin_indicadores_ni_titulo(): void
    {
        $enfermera = $this->usuario('Enfermería');
        $enfermera->forceFill(['name' => 'Rosa Ficticia Prueba', 'professional_title' => 'Dr.'])->save();
        $p = $this->paciente($enfermera);
        $this->consulta($enfermera, $p, '2026-11-26 10:00:00', ['doctor_id' => null]);

        $this->actingAs($enfermera)->get('/v2/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('indicators.scope', 'ninguno')
                ->where('indicators.figures', null)
                ->where('today.greeting_name', 'Rosa')
                ->has('todayAppointments')
                ->has('pinnedPatients')
            );
    }

    public function test_el_saludo_del_medico_usa_el_titulo_solo_con_certeza(): void
    {
        $conTituloEnNombre = $this->medico();
        $conTituloEnNombre->forceFill(['name' => 'Dra. Ana Ficticia', 'professional_title' => 'Dr.'])->save();
        $sinCerteza = $this->medico();
        $sinCerteza->forceFill(['name' => 'Ma. Fernanda Ficticia', 'professional_title' => 'Dr.'])->save();

        $this->actingAs($conTituloEnNombre)->get('/v2/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('today.greeting_name', 'Dra. Ana'));
        $this->actingAs($sinCerteza)->get('/v2/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('today.greeting_name', 'Ma. Fernanda'));
    }

    public function test_sin_medico_ni_capturista_no_cuenta_siempre_como_paciente_nuevo(): void
    {
        $a = $this->medico();
        $admin = $this->usuario('Administrador');
        $p = $this->paciente($a);
        $this->consulta($a, $p, '2026-11-01 10:00:00');
        foreach (['2026-11-23 10:00:00', '2026-11-24 10:00:00', '2026-11-25 10:00:00'] as $c) {
            $this->consulta($a, $p, $c, ['doctor_id' => null, 'created_by_user_id' => null]);
        }

        $totales = $this->indicadores($admin, '7d')['figures']['totals'];

        $this->assertSame(['consultations' => 3, 'first_time' => 1, 'follow_up' => 2], $totales);
    }

    // ── Últimas consultas ────────────────────────────────────────────────────────────────────────────────────────

    public function test_ultimas_consultas_no_se_calculan_al_cargar_y_al_abrirse_respetan_la_visibilidad(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $mio = $this->paciente($a);
        $ajeno = $this->paciente($b);
        foreach (['2026-11-20 10:00:00', '2026-11-21 10:00:00', '2026-11-22 10:00:00', '2026-11-23 10:00:00', '2026-11-24 10:00:00', '2026-11-25 10:00:00'] as $c) {
            $this->consulta($a, $mio, $c);
        }
        $ultima = $this->consulta($a, $mio, '2026-11-28 23:30:00'); // hora de pared: es hoy, no mañana
        $this->consulta($b, $ajeno, '2026-11-28 09:00:00');

        $this->actingAs($a)->get('/v2/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->missing('latestConsultations'));

        $props = $this->recargaParcial($a, 'latestConsultations');
        $lista = $props['latestConsultations'];
        $this->assertCount(5, $lista);
        $this->assertSame($ultima->id, $lista[0]['id']);
        $this->assertSame('28/11/2026', $lista[0]['date']);
        $this->assertSame('23:30', $lista[0]['time']);
        $this->assertNotContains($ajeno->id, array_column($lista, 'patient_id'));
        $this->assertArrayNotHasKey('indicators', $props);

        // Administración ve las del establecimiento, como antes.
        $deAdmin = $this->recargaParcial($this->usuario('Administrador'), 'latestConsultations')['latestConsultations'];
        $this->assertContains($ajeno->id, array_column($deAdmin, 'patient_id'));
    }

    public function test_la_consulta_sin_medico_invalida_la_cache_de_quien_la_capturo(): void
    {
        $a = $this->medico();
        $p = $this->paciente($a);
        $this->consulta($a, $p, '2026-11-01 10:00:00');
        $this->assertSame(0, $this->total($a));

        $this->consulta($a, $p, '2026-11-27 10:00:00', ['doctor_id' => null]);

        $this->assertSame(1, $this->total($a));
    }

    // ── Agenda y tarjetas de «Por atender» ───────────────────────────────────────────────────────────────────────

    public function test_la_agenda_marca_primera_vez_con_el_medico_de_la_cita(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $conOtro = $this->paciente($a);
        $conmigo = $this->paciente($a);
        $sinHistoria = $this->paciente($a);
        $this->consulta($b, $conOtro, '2026-10-01 10:00:00');
        $this->consulta($a, $conmigo, '2026-10-01 10:00:00');

        foreach ([[$conOtro, '15:00'], [$conmigo, '16:00'], [$sinHistoria, '17:00']] as [$p, $hora]) {
            $this->cita($a, $p, $hora);
        }
        $this->cita($a, $conmigo, '18:00', Appointment::STATUS_CANCELED);

        $this->actingAs($a)->get('/v2/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Dashboard')
                ->has('todayAppointments', 3)
                ->where('todayAppointments.0.time', '15:00')
                ->where('todayAppointments.0.is_new_patient', true)
                ->where('todayAppointments.0.is_next', true)
                ->where('todayAppointments.1.is_new_patient', false)
                ->where('todayAppointments.2.is_new_patient', true)
                ->missing('todayAppointments.0.notes')
            );
    }

    public function test_resultados_recibidos_en_los_ultimos_siete_dias_sin_importados_ni_ajenos(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $mio = $this->paciente($a);
        $ajeno = $this->paciente($b);

        $this->resultado($mio, now()->subDays(2));
        $this->resultado($mio, now()->subDays(6));
        $this->resultado($mio, now()->subDays(8));                 // fuera de la ventana
        $this->resultado($mio, now()->subDay(), ['legacy_id' => 9001]); // importado del sistema anterior
        $this->resultado($ajeno, now()->subDay());                 // paciente de otro médico

        $this->actingAs($a)->get('/v2/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('resultsRecent', 2));
    }

    public function test_la_recarga_parcial_del_periodo_solo_calcula_los_indicadores(): void
    {
        $m = $this->medico();
        $p = $this->paciente($m);
        $this->consulta($m, $p, '2025-06-01 10:00:00');
        $this->cita($m, $p, '15:00');

        $version = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $respuesta = $this->actingAs($m)->get('/v2/dashboard?periodo=3m', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'V2/Dashboard',
            'X-Inertia-Partial-Data' => 'indicators',
        ]);

        $respuesta->assertOk();
        $props = $respuesta->json('props');
        $this->assertSame('3m', $props['indicators']['period']['selected']);
        $this->assertArrayNotHasKey('todayAppointments', $props);
        $this->assertArrayNotHasKey('pinnedPatients', $props);
        $this->assertArrayNotHasKey('resultsRecent', $props);
    }

    // ── Ayudantes ────────────────────────────────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function indicadores(User $user, ?string $periodo = null, ?string $alcance = null): array
    {
        $query = http_build_query(array_filter(['periodo' => $periodo, 'alcance' => $alcance]));
        $url = '/v2/dashboard'.($query !== '' ? "?{$query}" : '');
        $ind = null;
        $this->actingAs($user)->get($url)
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$ind) {
                $ind = $page->toArray()['props']['indicators'];
            });

        return $ind;
    }

    private function total(User $user, string $periodo = '7d'): int
    {
        return $this->indicadores($user, $periodo)['figures']['totals']['consultations'];
    }

    /** Props de una recarga parcial de Inertia que pide solo $prop. @return array<string, mixed> */
    private function recargaParcial(User $user, string $prop): array
    {
        $version = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $respuesta = $this->actingAs($user)->get('/v2/dashboard', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'V2/Dashboard',
            'X-Inertia-Partial-Data' => $prop,
        ]);
        $respuesta->assertOk();

        return $respuesta->json('props');
    }

    /** Consultas SQL sobre `consultations` que salen de DashboardIndicatorsService::forUser mientras corre $accion. */
    private function consultasSqlDelServicio(callable $accion): int
    {
        $n = 0;
        $escuchar = true;
        DB::listen(function ($q) use (&$n, &$escuchar) {
            if (! $escuchar || ! str_contains($q->sql, 'consultations')) {
                return;
            }
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 80) as $marco) {
                if (($marco['class'] ?? '') === DashboardIndicatorsService::class && ($marco['function'] ?? '') === 'forUser') {
                    $n++;

                    return;
                }
            }
        });
        $accion();
        $escuchar = false;

        return $n;
    }

    private function usuario(string $rol): User
    {
        $u = User::factory()->create(['current_organization_id' => $this->org->id]);
        $u->assignRole($rol);
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function medico(?string $rolExtra = null): User
    {
        $u = $this->usuario('Médico');
        if ($rolExtra) {
            $u->assignRole($rolExtra);
        }
        Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $u->id]);

        return $u;
    }

    /** Médico con cuenta y perfil en otro establecimiento (el actual del usuario es ese otro). */
    private function medicoDe(Organization $org): User
    {
        $u = User::factory()->create(['current_organization_id' => $org->id]);
        $u->assignRole('Médico');
        $u->organizations()->attach($org->id);
        Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $u->id]);

        return $u;
    }

    private function paciente(User $titular): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $titular->id]);
        $p->doctors()->attach($titular->id, ['role' => 'owner', 'access_granted_at' => now()]);

        return $p;
    }

    /** @param  array<string, mixed>  $extra */
    private function consulta(User $medico, Patient $p, string $cuando, array $extra = []): Consultation
    {
        $doctorId = Doctor::query()->where('user_id', $medico->id)->value('id');

        return Consultation::factory()->create(array_merge([
            'organization_id' => $this->org->id, 'patient_id' => $p->id, 'doctor_id' => $doctorId,
            'created_by_user_id' => $medico->id, 'consulted_at' => $cuando,
        ], $extra));
    }

    private function cita(User $medico, Patient $p, string $horaLocal, string $estado = Appointment::STATUS_CONFIRMED): Appointment
    {
        $inicio = Carbon::parse("2026-11-28 {$horaLocal}:00", 'America/Chihuahua')->utc();

        return Appointment::factory()->create([
            'user_id' => $medico->id, 'doctor_id' => Doctor::query()->where('user_id', $medico->id)->value('id'),
            'patient_id' => $p->id, 'start' => $inicio, 'end' => $inicio->copy()->addMinutes(30), 'status' => $estado,
            'notes' => 'Nota ficticia que no debe viajar al tablero',
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function resultado(Patient $p, Carbon $creado, array $extra = []): void
    {
        $r = ClinicalResult::factory()->create(array_merge([
            'organization_id' => $this->org->id, 'patient_id' => $p->id,
        ], $extra));
        DB::table('clinical_results')->where('id', $r->id)->update(['created_at' => $creado]);
    }
}
