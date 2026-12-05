<?php

namespace Tests\Feature\Security;

use App\Export\ExclieExportProfile;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Exclie\DataExport\Models\DataExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Respaldo del expediente en JSON Lines (`/data-export`, 2026-08-19): antes bastaba con tener sesión para pedirlo y
 * el perfil acotaba con Patient::visibleTo, que en la cola no revisa caducidad de accesos y deja pasar a los
 * pacientes del médico titular de un equipo. Ahora rige el mismo alcance que la copia completa: el médico se lleva
 * sus pacientes (titular o creador) y el administrador, los de su establecimiento. Datos ficticios.
 *
 * Establecimiento A: médica A (titular de pA), médico C (miembro del equipo de A, titular de pC), médico D (con acceso
 * temporal ya vencido a pA), una asistente y un administrador. Establecimiento Z: médico Z con su paciente pZ.
 */
class RespaldoExpedienteAccesoTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgZ;

    private User $medicaA;

    private User $medicoC;

    private User $medicoD;

    private User $asistente;

    private User $admin;

    private User $medicoZ;

    private Patient $pA;

    private Patient $pC;

    private Patient $pZ;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['Médico', 'Asistente', 'Administrador', 'Paciente', 'Enfermería'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-'.uniqid(), 'status' => 'active']);
        $this->orgZ = Organization::create(['name' => 'Org Z', 'slug' => 'org-z-'.uniqid(), 'status' => 'active']);

        $this->medicaA = $this->usuario('resp-medica-a', 'Médico', $this->orgA);
        $this->medicoC = $this->usuario('resp-medico-c', 'Médico', $this->orgA);
        $this->medicoD = $this->usuario('resp-medico-d', 'Médico', $this->orgA);
        $this->asistente = $this->usuario('resp-asistente', 'Asistente', $this->orgA);
        // Membresía como la dejaron las importaciones del sistema anterior para un administrador.
        $this->admin = $this->usuario('resp-admin', 'Administrador', $this->orgA, 'Administrador');
        $this->medicoZ = $this->usuario('resp-medico-z', 'Médico', $this->orgZ);

        $this->pA = $this->paciente($this->orgA, $this->medicaA);
        $this->pC = $this->paciente($this->orgA, $this->medicoC);
        $this->pZ = $this->paciente($this->orgZ, $this->medicoZ);

        // C y la asistente son del equipo de A.
        foreach ([$this->medicoC, $this->asistente] as $miembro) {
            DB::table('doctor_team_members')->insert([
                'organization_id' => $this->orgA->id, 'principal_user_id' => $this->medicaA->id,
                'member_user_id' => $miembro->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // D tuvo acceso temporal a pA y ya venció.
        $this->pA->doctors()->attach($this->medicoD->id, [
            'role' => 'guest', 'access_granted_at' => now()->subDays(10), 'access_expires_at' => now()->subDay(),
            'permissions' => json_encode(['view_all_consultations' => true]),
        ]);

        foreach ([[$this->pA, $this->medicaA], [$this->pC, $this->medicoC], [$this->pZ, $this->medicoZ]] as [$p, $autor]) {
            Consultation::withoutGlobalScopes()->create([
                'organization_id' => $p->organization_id, 'patient_id' => $p->id, 'created_by_user_id' => $autor->id,
                'consulted_at' => now()->subDay(), 'reason' => 'Consulta ficticia',
            ]);
        }
    }

    public function test_una_asistente_no_puede_pedir_el_respaldo(): void
    {
        Bus::fake();

        $this->actingAs($this->asistente)->postJson('/data-export', ['consent' => true])->assertForbidden();

        $this->assertSame(0, DataExport::query()->count());
    }

    public function test_un_usuario_paciente_no_puede_pedir_el_respaldo(): void
    {
        Bus::fake();
        $usuarioPaciente = $this->usuario('resp-paciente', 'Paciente', $this->orgA);

        $this->actingAs($usuarioPaciente)->postJson('/data-export', ['consent' => true])->assertForbidden();
    }

    public function test_la_medica_titular_si_puede_pedirlo(): void
    {
        Bus::fake();

        $this->actingAs($this->medicaA)->postJson('/data-export', ['consent' => true])->assertStatus(202);
    }

    public function test_el_miembro_de_equipo_se_lleva_sus_pacientes_y_no_los_del_titular(): void
    {
        $ids = $this->pacientesDelRespaldo($this->medicoC);

        $this->assertContains($this->pC->id, $ids);
        $this->assertNotContains($this->pA->id, $ids, 'El respaldo de un médico del equipo no debe llevarse a los pacientes del titular');
        $this->assertSame([$this->pC->id], $this->consultasDelRespaldo($this->medicoC, 'patient_id'));
    }

    public function test_un_acceso_temporal_vencido_no_entra_al_respaldo(): void
    {
        $this->assertNotContains($this->pA->id, $this->pacientesDelRespaldo($this->medicoD));
        $this->assertSame([], $this->consultasDelRespaldo($this->medicoD, 'patient_id'));
    }

    public function test_el_administrador_se_lleva_su_establecimiento_y_nada_de_otro(): void
    {
        $ids = $this->pacientesDelRespaldo($this->admin);

        sort($ids);
        $esperados = [$this->pA->id, $this->pC->id];
        sort($esperados);
        $this->assertSame($esperados, $ids);
        $this->assertNotContains($this->pZ->id, $this->consultasDelRespaldo($this->admin, 'patient_id'));
    }

    public function test_las_secciones_de_hijos_solo_traen_pacientes_del_alcance(): void
    {
        foreach (app(ExclieExportProfile::class)->sections($this->medicoC) as $section) {
            $columna = $section->key === 'pacientes' ? 'id' : 'patient_id';
            $ids = ($section->query)()->pluck($columna)->unique()->values()->all();
            $this->assertNotContains($this->pA->id, $ids, "La sección {$section->key} trae un paciente ajeno");
        }
    }

    public function test_sin_alcance_no_hay_secciones(): void
    {
        $this->assertSame([], app(ExclieExportProfile::class)->sections($this->asistente));
    }

    // ── Administrador: el establecimiento completo solo con membresía de administración o de dueño ──────────────

    public function test_un_administrador_con_membresia_de_simple_miembro_no_exporta_el_establecimiento(): void
    {
        Bus::fake();
        $miembro = $this->usuario('resp-admin-miembro', 'Administrador', $this->orgA, 'member');

        $this->assertSame([], app(ExclieExportProfile::class)->sections($miembro));
        $this->actingAs($miembro)->postJson('/data-export', ['consent' => true])->assertForbidden();
        $this->assertSame(0, DataExport::query()->count());
    }

    public function test_un_administrador_medico_con_membresia_de_miembro_se_lleva_solo_sus_pacientes(): void
    {
        $adminMedico = $this->usuario('resp-admin-medico', 'Administrador', $this->orgA, 'member');
        $adminMedico->assignRole('Médico');
        $propio = $this->paciente($this->orgA, $adminMedico);

        $this->assertSame([$propio->id], $this->pacientesDelRespaldo($adminMedico));
    }

    public function test_la_membresia_de_dueno_si_exporta_el_establecimiento(): void
    {
        $dueno = $this->usuario('resp-admin-dueno', 'Administrador', $this->orgA, 'owner');

        $ids = $this->pacientesDelRespaldo($dueno);
        sort($ids);
        $esperados = [$this->pA->id, $this->pC->id];
        sort($esperados);
        $this->assertSame($esperados, $ids);
    }

    // ── Temporales en claro ───────────────────────────────────────────────────────────────────────────────────────

    public function test_si_el_armado_falla_se_borran_los_temporales_en_claro(): void
    {
        // El ensamblado falla a propósito: v1 solo escribe a discos locales.
        config(['data-export.disk' => 'gcs']);

        try {
            app(\App\Domain\Clinical\Actions\RequestDataExportAction::class)->execute($this->medicaA, '127.0.0.1');
        } catch (\Throwable) {
            // En la cola sync la falla del último job sube hasta aquí; lo que importa es lo que queda en disco.
        }

        $export = DataExport::query()->latest('id')->firstOrFail();
        $this->assertSame(\Exclie\DataExport\Enums\ExportStatus::Failed, $export->fresh()->status);
        $this->assertDirectoryDoesNotExist(storage_path('app/data-export-tmp/'.$export->uuid), 'Quedaron las partes en claro tras la falla');
    }

    public function test_si_termina_bien_no_quedan_temporales_y_queda_el_zip(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $export = app(\App\Domain\Clinical\Actions\RequestDataExportAction::class)->execute($this->medicaA, '127.0.0.1')->fresh();

        $this->assertSame(\Exclie\DataExport\Enums\ExportStatus::Ready, $export->status, (string) $export->error);
        $this->assertDirectoryDoesNotExist(storage_path('app/data-export-tmp/'.$export->uuid));
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($export->path);
    }

    /** @return list<int> */
    private function pacientesDelRespaldo(User $user): array
    {
        $sections = app(ExclieExportProfile::class)->sections($user);
        $pacientes = collect($sections)->firstWhere('key', 'pacientes');

        return ($pacientes->query)()->pluck('patients.id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** @return list<int> */
    private function consultasDelRespaldo(User $user, string $columna): array
    {
        $sections = app(ExclieExportProfile::class)->sections($user);
        $consultas = collect($sections)->firstWhere('key', 'consultas');

        return ($consultas->query)()->pluck($columna)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function usuario(string $alias, string $rol, Organization $org, string $membresia = 'member'): User
    {
        $u = User::factory()->create([
            'email' => "{$alias}@example.test", 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $org->id,
        ]);
        $u->assignRole($rol);
        $u->organizations()->attach($org->id, ['role' => $membresia]);

        return $u;
    }

    private function paciente(Organization $org, User $titular): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $titular->id]);
        $p->doctors()->attach($titular->id, [
            'role' => 'owner', 'access_granted_at' => now(), 'permissions' => json_encode(['view_all_consultations' => true]),
        ]);

        return $p;
    }
}
