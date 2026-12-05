<?php

namespace Tests\Feature\Ai;

use App\Ai\Agents\ResidenteConsultorio;
use App\Ai\Agents\ResidenteExpediente;
use App\Ai\Tools\DashboardIndicatorsTool;
use App\Ai\Tools\PatientContextTool;
use App\Domain\Clinical\Services\ClinicalMap\ClinicalMapBuilder;
use App\Domain\Clinical\Services\DashboardIndicatorsService;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\Request as ToolRequest;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Regla 12 en la integración de la interfaz nueva (prog/interfaz-1, 28-nov-2026): el Residente sabe que las pestañas
 * del expediente solo existen con contenido y que lo nuevo entra por «Agregar al expediente», lee el resumen del mapa
 * clínico con la misma visibilidad de consultas que el mapa y da las cifras del tablero con el alcance del propio
 * usuario. Datos 100 % ficticios.
 */
class ResidenteConoceInterfazNuevaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:00:00', 'UTC'));
        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'Enfermería'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->org = Organization::create([
            'name' => 'Consultorio ficticio R12', 'slug' => 'r12-'.uniqid(), 'status' => 'active', 'timezone' => 'America/Chihuahua',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Texto del Residente del expediente ──────────────────────────────────────────────────────────────────────────

    public function test_el_residente_del_expediente_sabe_de_pestanas_por_contenido_agregar_y_mapa(): void
    {
        $medico = $this->medico();
        $txt = (new ResidenteExpediente($medico, $this->paciente($medico)))->instructions();

        $this->assertStringContainsString('solo aparecen cuando tienen contenido', $txt);
        $this->assertStringContainsString('la pantalla abre «Agregar al expediente»', $txt);
        $this->assertStringContainsString('entra por el botón «Agregar al expediente»', $txt);
        $this->assertStringContainsString('`mapa_clinico`', $txt);
        $this->assertStringContainsString('DEDUCIDAS', $txt);
        // Ya no promete que cada pestaña existe siempre ni que el informe de aseguradora solo nace «en su tab».
        $this->assertStringNotContainsString('Los informes de aseguradora se generan en su tab', $txt);
    }

    // ── Mapa clínico en el contexto del paciente ────────────────────────────────────────────────────────────────────

    public function test_el_mapa_clinico_del_residente_respeta_la_visibilidad_del_mapa(): void
    {
        $titular = $this->medico();
        $invitado = $this->medico();
        $p = $this->paciente($titular);
        $this->ligar($p, $invitado, viewAll: false, role: 'guest');

        $this->consultaClinica($p, $titular, '2026-03-10 10:00:00', ['Z99.1', 'Diagnostico AJENO'], 'Farmaco AJENO 5 mg');
        $this->consultaClinica($p, $invitado, '2026-06-01 10:00:00', ['Z00.0', 'Diagnostico PROPIO'], 'Farmaco PROPIO 5 mg');

        // Invitado sin view_all_consultations: solo lo de su consulta, igual que su graph-data.
        $this->actingAs($invitado);
        $crudo = (new PatientContextTool($p->fresh(), $invitado))->handle(new ToolRequest(['section' => 'mapa_clinico']));
        $mapa = json_decode($crudo, true)['mapa_clinico'];

        $this->assertStringNotContainsString('AJENO', $crudo);
        $this->assertStringContainsString('PROPIO', $crudo);
        $this->assertTrue($mapa['solo_consultas_propias']);
        $this->assertSame(['Z00.0 Diagnostico PROPIO'], array_column($mapa['diagnosticos'], 'diagnostico'));

        $graph = $this->getJson("/v2/patients/{$p->id}/graph-data")->assertOk()->json('mapa');
        $this->assertSame((new ClinicalMapBuilder)->summarize($graph), $mapa, 'mismo resumen que el mapa que ve el invitado');

        // El titular ve las dos consultas.
        $this->actingAs($titular);
        $delTitular = json_decode((new PatientContextTool($p->fresh(), $titular))->handle(new ToolRequest(['section' => 'mapa_clinico'])), true)['mapa_clinico'];
        $this->assertFalse($delTitular['solo_consultas_propias']);
        $this->assertEqualsCanonicalizing(
            ['Z99.1 Diagnostico AJENO', 'Z00.0 Diagnostico PROPIO'],
            array_column($delTitular['diagnosticos'], 'diagnostico'),
        );
        $this->assertEqualsCanonicalizing(['Farmaco AJENO 5 mg', 'Farmaco PROPIO 5 mg'], array_column($delTitular['medicamentos'], 'medicamento'));
    }

    public function test_el_mapa_clinico_no_existe_en_el_portal_del_paciente(): void
    {
        $medico = $this->medico();
        $p = $this->paciente($medico);
        $this->consultaClinica($p, $medico, '2026-06-01 10:00:00', ['Z00.0', 'Diagnostico PROPIO'], 'Farmaco PROPIO 5 mg');

        $this->actingAs($medico);
        $out = json_decode((new PatientContextTool($p->fresh(), $medico, forPatient: true))->handle(new ToolRequest(['section' => 'mapa_clinico'])), true);

        $this->assertArrayNotHasKey('mapa_clinico', $out);
        $this->assertArrayHasKey('alergias', $out, 'cae al perfil, como tendencias');
    }

    // ── Cifras del tablero ──────────────────────────────────────────────────────────────────────────────────────────

    public function test_las_cifras_del_tablero_son_las_del_propio_medico_y_coinciden_con_su_tablero(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $p = $this->paciente($a);
        $q = $this->paciente($b);

        $this->consultaTablero($a, $p, '2026-11-25 10:00:00');
        $this->consultaTablero($a, $p, '2026-11-27 12:00:00');
        $this->consultaTablero($b, $q, '2026-11-26 09:00:00');

        $this->actingAs($a);
        $out = json_decode((new DashboardIndicatorsTool($a))->handle(new ToolRequest(['periodo' => '7d'])), true);

        $this->assertSame('sus consultas', $out['alcance']);
        $this->assertSame('7 días', $out['periodo']);
        $this->assertSame([2, 1, 1], [$out['consultas'], $out['primera_vez'], $out['subsecuentes']]);
        $this->assertCount(7, $out['por_barra']);

        $tablero = app(DashboardIndicatorsService::class)->forUser($a, orgNow()->toImmutable(), '7d');
        $this->assertSame($tablero['figures']['totals']['consultations'], $out['consultas']);
        $this->assertSame($tablero['figures']['totals']['first_time'], $out['primera_vez']);
    }

    public function test_administracion_sin_perfil_ve_el_establecimiento_y_enfermeria_no_tiene_cifras(): void
    {
        $a = $this->medico();
        $b = $this->medico();
        $this->consultaTablero($a, $this->paciente($a), '2026-11-25 10:00:00');
        $this->consultaTablero($b, $this->paciente($b), '2026-11-26 09:00:00');

        $admin = $this->usuario('Administrador');
        $this->actingAs($admin);
        $deAdmin = json_decode((new DashboardIndicatorsTool($admin))->handle(new ToolRequest(['periodo' => '7d'])), true);
        $this->assertSame('todo el establecimiento', $deAdmin['alcance']);
        $this->assertSame(2, $deAdmin['consultas']);

        $enfermeria = $this->usuario('Enfermería');
        $this->actingAs($enfermeria);
        $deEnfermeria = json_decode((new DashboardIndicatorsTool($enfermeria))->handle(new ToolRequest([])), true);
        $this->assertSame('sin indicadores', $deEnfermeria['alcance']);
        $this->assertArrayNotHasKey('consultas', $deEnfermeria);
    }

    public function test_un_medico_sin_consultas_recibe_la_nota_y_no_cifras_inventadas(): void
    {
        $nuevo = $this->medico();
        $this->actingAs($nuevo);
        $out = json_decode((new DashboardIndicatorsTool($nuevo))->handle(new ToolRequest(['periodo' => '12m'])), true);

        $this->assertSame('sus consultas', $out['alcance']);
        $this->assertSame('7 días', $out['periodo'], 'un periodo aún cerrado cae en el sugerido, como en el tablero');
        $this->assertArrayNotHasKey('consultas', $out);
        $this->assertStringContainsString('Todavía no hay consultas', $out['nota']);
    }

    public function test_la_tool_del_tablero_esta_en_el_residente_del_consultorio(): void
    {
        $medico = $this->medico();
        $agente = new ResidenteConsultorio($medico);
        $clases = array_map(fn ($t) => $t::class, is_array($agente->tools()) ? $agente->tools() : iterator_to_array($agente->tools()));

        $this->assertContains(DashboardIndicatorsTool::class, $clases);
        $this->assertStringContainsString('TABLERO DE INICIO', $agente->instructions());
        $this->assertStringContainsString('alcance del propio usuario', $agente->instructions());
    }

    // ── Ayudantes ───────────────────────────────────────────────────────────────────────────────────────────────────

    private function usuario(string $rol): User
    {
        $u = User::factory()->create([
            'current_organization_id' => $this->org->id,
            'email_verified_at' => now(),
            'password_changed_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $u->assignRole($rol);
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function medico(): User
    {
        $u = $this->usuario('Médico');
        Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $u->id]);

        return $u;
    }

    private function paciente(User $titular): Patient
    {
        $p = Patient::factory()->create([
            'organization_id' => $this->org->id, 'created_by_user_id' => $titular->id,
            'first_name' => 'Ficticio', 'paternal_last_name' => 'Regla Doce', 'sex' => 'F', 'birth_date' => '1975-02-03',
        ]);
        $this->ligar($p, $titular);

        return $p;
    }

    private function ligar(Patient $p, User $u, bool $viewAll = true, string $role = 'owner'): void
    {
        $p->doctors()->syncWithoutDetaching([$u->id => [
            'role' => $role,
            'permissions' => json_encode(['view_all_consultations' => $viewAll]),
            'granted_by_user_id' => $u->id,
            'access_granted_at' => now(),
        ]]);
    }

    /** @param  array{0: string, 1: string}  $dx */
    private function consultaClinica(Patient $p, User $autor, string $cuando, array $dx, string $rx): Consultation
    {
        $c = Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $p->id, 'created_by_user_id' => $autor->id,
            'doctor_id' => Doctor::query()->where('user_id', $autor->id)->value('id'),
            'consulted_at' => $cuando, 'visit_kind' => 'SUBSECUENTE',
        ]);
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => $dx[0], 'description' => $dx[1], 'is_primary' => true]);
        ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => $rx, 'dosage' => '1 tab', 'frequency' => 'c/24 h', 'duration' => '30 días']);

        return $c;
    }

    private function consultaTablero(User $medico, Patient $p, string $cuando): Consultation
    {
        return Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $p->id,
            'doctor_id' => Doctor::query()->where('user_id', $medico->id)->value('id'),
            'created_by_user_id' => $medico->id, 'consulted_at' => $cuando,
        ]);
    }
}
