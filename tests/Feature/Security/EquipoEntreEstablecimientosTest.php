<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Events\PatientCreated;
use App\Domain\Clinical\Services\DoctorTeamService;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Listeners\SharePatientWithTeamMembers;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * H2 de la revisión de acceso del 2026-11-28: un médico de otro establecimiento agregaba a cualquiera a «su equipo»
 * solo con el correo y, cuando la agregada abría a sus pacientes, quedaba como dueño de ellos. Datos ficticios.
 *
 * Establecimiento A: la médica A con su paciente. Establecimiento Z: un médico que se registró solo.
 */
class EquipoEntreEstablecimientosTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgZ;

    private User $medicaA;

    private User $medicoZ;

    private Patient $pacienteA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['Médico', 'Asistente'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-'.uniqid(), 'status' => 'active']);
        $this->orgZ = Organization::create(['name' => 'Org Z', 'slug' => 'org-z-'.uniqid(), 'status' => 'active']);

        $this->medicaA = $this->usuario('h2-medica-a', 'Médico', $this->orgA);
        $this->medicoZ = $this->usuario('h2-medico-z', 'Médico', $this->orgZ);
        $this->pacienteA = $this->paciente($this->orgA, $this->medicaA);
    }

    private function usuario(string $alias, string $rol, Organization $org): User
    {
        $u = User::factory()->create([
            'email' => "{$alias}@example.test", 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $org->id,
        ]);
        $u->assignRole($rol);
        $u->organizations()->attach($org->id);

        return $u;
    }

    private function paciente(Organization $org, User $titular): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $titular->id]);
        $p->doctors()->attach($titular->id, ['role' => 'owner', 'access_granted_at' => now()]);

        return $p;
    }

    /** Vínculo que ya existiera en la base (creado antes de este arreglo o por otra vía). */
    private function vinculo(User $principal, User $miembro, Organization $org): void
    {
        DB::table('doctor_team_members')->insert([
            'organization_id' => $org->id, 'principal_user_id' => $principal->id, 'member_user_id' => $miembro->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pivote(Patient $p, User $u): bool
    {
        return DB::table('doctor_patient')->where('patient_id', $p->id)->where('user_id', $u->id)->exists();
    }

    // ── El atacante ya no puede ─────────────────────────────────────────────

    public function test_h2_no_se_agrega_al_equipo_a_un_medico_de_otro_establecimiento(): void
    {
        $this->actingAs($this->medicoZ)
            ->post(route('v2.team.store'), ['email' => $this->medicaA->email])
            ->assertSessionHasErrors(['email' => DoctorTeamService::MEMBER_NOT_FOUND]);

        $this->assertSame(0, DB::table('doctor_team_members')->count());
    }

    public function test_h2_el_mensaje_no_revela_si_el_correo_existe_en_otro_establecimiento(): void
    {
        $this->actingAs($this->medicoZ)
            ->post(route('v2.team.store'), ['email' => 'nadie-'.uniqid().'@example.test'])
            ->assertSessionHasErrors(['email' => DoctorTeamService::MEMBER_NOT_FOUND]);

        $this->actingAs($this->medicoZ)
            ->post(route('v2.team.store'), ['email' => $this->medicaA->email])
            ->assertSessionHasErrors(['email' => DoctorTeamService::MEMBER_NOT_FOUND]);
    }

    public function test_h2_el_servicio_tampoco_crea_el_vinculo_entre_establecimientos(): void
    {
        $this->actingAs($this->medicoZ);

        try {
            app(DoctorTeamService::class)->addMember($this->medicoZ, $this->medicaA);
            $this->fail('Se creó un vínculo de equipo entre establecimientos distintos.');
        } catch (ValidationException) {
            $this->assertSame(0, DB::table('doctor_team_members')->count());
        }
    }

    public function test_h2_un_vinculo_entre_establecimientos_no_hace_dueno_al_principal_cuando_ella_abre_su_paciente(): void
    {
        $this->vinculo($this->medicoZ, $this->medicaA, $this->orgZ);

        $this->actingAs($this->medicaA)->get(route('v2.patients.show', $this->pacienteA))->assertOk();

        $this->assertFalse($this->pivote($this->pacienteA, $this->medicoZ));
    }

    public function test_h2_un_companero_de_equipo_de_otro_establecimiento_no_queda_ligado(): void
    {
        // Equipo legítimo de A con una asistente de A, más un miembro heredado de otro establecimiento.
        $asistente = $this->usuario('h2-asistente-a', 'Asistente', $this->orgA);
        $this->vinculo($this->medicaA, $asistente, $this->orgA);
        $this->vinculo($this->medicaA, $this->medicoZ, $this->orgA);
        $nuevo = $this->paciente($this->orgA, $asistente);

        $this->actingAs($asistente)->get(route('v2.patients.show', $nuevo))->assertOk();

        $this->assertTrue($this->pivote($nuevo, $this->medicaA));
        $this->assertFalse($this->pivote($nuevo, $this->medicoZ));
    }

    public function test_h2_el_paciente_nuevo_no_se_comparte_con_un_miembro_de_otro_establecimiento(): void
    {
        $this->vinculo($this->medicoZ, $this->medicaA, $this->orgZ);
        $pacienteZ = $this->paciente($this->orgZ, $this->medicoZ);

        app(SharePatientWithTeamMembers::class)->handle(new PatientCreated($pacienteZ, $this->medicoZ));

        $this->assertFalse($this->pivote($pacienteZ, $this->medicaA));
    }

    // ── Los usos legítimos siguen funcionando ───────────────────────────────

    public function test_la_medica_agrega_a_un_colega_de_su_establecimiento_y_el_ve_sus_pacientes(): void
    {
        $colega = $this->usuario('h2-colega-a', 'Médico', $this->orgA);

        $this->actingAs($this->medicaA)
            ->post(route('v2.team.store'), ['email' => $colega->email])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('v2.team.index'));

        // La invitación queda pendiente y no da acceso hasta que el colega acepta.
        $fila = DB::table('doctor_team_members')
            ->where('principal_user_id', $this->medicaA->id)->where('member_user_id', $colega->id)->first();
        $this->assertSame('pending', $fila->status);
        $this->assertFalse($this->pivote($this->pacienteA, $colega));

        $this->actingAs($colega)->post(route('v2.team.accept', $fila->id))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('doctor_team_members', [
            'principal_user_id' => $this->medicaA->id, 'member_user_id' => $colega->id, 'status' => 'active',
        ]);
        $this->assertTrue($this->pivote($this->pacienteA, $colega));
    }

    public function test_la_asistente_del_equipo_sigue_viendo_y_abriendo_los_pacientes_de_su_medica(): void
    {
        $asistente = $this->usuario('h2-asistente-b', 'Asistente', $this->orgA);
        $this->vinculo($this->medicaA, $asistente, $this->orgA);

        $this->actingAs($asistente);
        $this->assertTrue(Patient::visibleTo($asistente)->whereKey($this->pacienteA->id)->exists());

        $this->get(route('v2.patients.show', $this->pacienteA))->assertOk();
    }

    public function test_el_paciente_que_abre_la_asistente_queda_tambien_con_su_medica(): void
    {
        $asistente = $this->usuario('h2-asistente-c', 'Asistente', $this->orgA);
        $this->vinculo($this->medicaA, $asistente, $this->orgA);
        $nuevo = $this->paciente($this->orgA, $asistente);

        $this->actingAs($asistente)->get(route('v2.patients.show', $nuevo))->assertOk();

        $this->assertDatabaseHas('doctor_patient', ['patient_id' => $nuevo->id, 'user_id' => $this->medicaA->id, 'role' => 'owner']);
    }

    public function test_el_paciente_nuevo_del_medico_se_comparte_con_su_equipo_del_mismo_establecimiento(): void
    {
        $asistente = $this->usuario('h2-asistente-d', 'Asistente', $this->orgA);
        $this->vinculo($this->medicaA, $asistente, $this->orgA);
        $nuevo = $this->paciente($this->orgA, $this->medicaA);

        app(SharePatientWithTeamMembers::class)->handle(new PatientCreated($nuevo, $this->medicaA));

        $this->assertTrue($this->pivote($nuevo, $asistente));
    }
}
