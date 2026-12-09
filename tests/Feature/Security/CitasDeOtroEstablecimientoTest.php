<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * AppointmentPolicy dejaba ver, editar y borrar cualquier cita por id a Super Admin, Administrador, Asistente,
 * Recepción y Enfermería, sin mirar el establecimiento. Appointment no tiene organization_id y el scope global no filtra
 * al Administrador, así que uno de otro establecimiento abría la cita con el paciente completo. También se cubren el
 * cambio de estado de la cita y la agenda, que deben seguir la misma regla. Datos ficticios.
 */
class CitasDeOtroEstablecimientoTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgZ;

    private User $medicaA;

    private Doctor $doctorA;

    private Patient $pacienteA;

    private Appointment $citaA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Recepción', 'Enfermería'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-'.uniqid(), 'status' => 'active']);
        $this->orgZ = Organization::create(['name' => 'Org Z', 'slug' => 'org-z-'.uniqid(), 'status' => 'active']);

        $this->medicaA = $this->usuario('citas-medica-a', 'Médico', $this->orgA);
        $this->doctorA = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicaA->id]);
        $this->pacienteA = Patient::factory()->create(['organization_id' => $this->orgA->id, 'created_by_user_id' => $this->medicaA->id]);
        $this->pacienteA->doctors()->attach($this->medicaA->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $this->citaA = $this->cita(['patient_id' => $this->pacienteA->id, 'patient_name' => 'Paciente Ficticio']);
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

    private function cita(array $attrs = []): Appointment
    {
        return Appointment::withoutGlobalScopes()->create($attrs + [
            'user_id' => $this->medicaA->id,
            'doctor_id' => $this->doctorA->id,
            'title' => 'Consulta ficticia',
            'start' => now()->addDay()->setTime(10, 0),
            'end' => now()->addDay()->setTime(11, 0),
            'status' => Appointment::STATUS_SCHEDULED,
        ]);
    }

    private function sigue(Appointment $c): bool
    {
        return Appointment::withoutGlobalScopes()->whereKey($c->id)->whereNull('deleted_at')->exists();
    }

    // ── El abuso ya no funciona ─────────────────────────────────────────────

    public function test_un_administrador_de_otro_establecimiento_no_abre_la_cita(): void
    {
        $adminZ = $this->usuario('citas-admin-z', 'Administrador', $this->orgZ);

        $this->actingAs($adminZ)->getJson(route('clinical.appointments.show', $this->citaA->id))->assertForbidden();
    }

    public function test_un_administrador_de_otro_establecimiento_no_edita_ni_borra_la_cita(): void
    {
        $adminZ = $this->usuario('citas-admin-z2', 'Administrador', $this->orgZ);

        $this->actingAs($adminZ)->putJson(route('clinical.appointments.update', $this->citaA->id), ['title' => 'Cambiada'])
            ->assertForbidden();
        $this->actingAs($adminZ)->postJson(route('clinical.appointments.cancel', $this->citaA->id), ['reason' => 'Motivo ficticio'])
            ->assertForbidden();
        $this->actingAs($adminZ)->deleteJson(route('clinical.appointments.destroy', $this->citaA->id))->assertForbidden();

        $this->assertTrue($this->sigue($this->citaA));
        $this->assertSame('Consulta ficticia', DB::table('appointments')->where('id', $this->citaA->id)->value('title'));
        $this->assertSame(Appointment::STATUS_SCHEDULED, DB::table('appointments')->where('id', $this->citaA->id)->value('status'));
    }

    public function test_un_bloqueo_de_horario_tampoco_se_abre_desde_otro_establecimiento(): void
    {
        $bloqueo = $this->cita(['patient_id' => null, 'title' => 'Bloqueo ficticio']);
        $adminZ = $this->usuario('citas-admin-z3', 'Administrador', $this->orgZ);

        $this->actingAs($adminZ)->getJson(route('clinical.appointments.show', $bloqueo->id))->assertForbidden();
    }

    public function test_recepcion_de_otro_establecimiento_con_un_pivote_viejo_no_abre_la_cita(): void
    {
        // Un pivote que quedó de otro flujo deja pasar el scope global; la política ya no.
        $recepcionZ = $this->usuario('citas-recepcion-z', 'Recepción', $this->orgZ);
        $this->pacienteA->doctors()->attach($recepcionZ->id, ['role' => 'guest', 'access_granted_at' => now()]);

        $this->actingAs($recepcionZ)->getJson(route('clinical.appointments.show', $this->citaA->id))->assertForbidden();
        $this->actingAs($recepcionZ)->deleteJson(route('clinical.appointments.destroy', $this->citaA->id))->assertForbidden();
        $this->assertTrue($this->sigue($this->citaA));
    }

    // ── El cambio de estado también respeta el establecimiento ──────────────

    /** Recepción de Z en el equipo de la médica, que trabaja en A y en Z: el scope global le deja cargar la cita de A. */
    private function recepcionDeZEnElEquipo(): User
    {
        $this->medicaA->organizations()->attach($this->orgZ->id);
        $recepcionZ = $this->usuario('citas-recepcion-z-equipo', 'Recepción', $this->orgZ);
        DB::table('doctor_team_members')->insert([
            'organization_id' => $this->orgZ->id, 'principal_user_id' => $this->medicaA->id, 'member_user_id' => $recepcionZ->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $recepcionZ;
    }

    public function test_recepcion_de_otro_establecimiento_no_cambia_el_estado_de_la_cita(): void
    {
        $recepcionZ = $this->recepcionDeZEnElEquipo();
        $this->actingAs($recepcionZ)->getJson(route('clinical.appointments.show', $this->citaA->id))->assertForbidden();

        $this->actingAs($recepcionZ)
            ->patchJson(route('clinical.appointments.update-status', $this->citaA->id), ['status' => Appointment::STATUS_CONFIRMED])
            ->assertForbidden()
            ->assertDontSee('Paciente Ficticio');

        $this->assertSame(Appointment::STATUS_SCHEDULED, DB::table('appointments')->where('id', $this->citaA->id)->value('status'));
    }

    public function test_la_recepcion_y_la_medica_del_establecimiento_siguen_cambiando_el_estado(): void
    {
        $recepcionA = $this->usuario('citas-recepcion-a', 'Recepción', $this->orgA);
        DB::table('doctor_team_members')->insert([
            'organization_id' => $this->orgA->id, 'principal_user_id' => $this->medicaA->id, 'member_user_id' => $recepcionA->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($recepcionA)
            ->patchJson(route('clinical.appointments.update-status', $this->citaA->id), ['status' => Appointment::STATUS_CONFIRMED])
            ->assertOk();
        $this->actingAs($this->medicaA)
            ->patchJson(route('clinical.appointments.update-status', $this->citaA->id), ['is_in_office' => true])
            ->assertOk();

        $this->assertSame(Appointment::STATUS_CONFIRMED, DB::table('appointments')->where('id', $this->citaA->id)->value('status'));
    }

    // ── La agenda no lista lo que la política niega ─────────────────────────

    /** Ids de la agenda tal como la arma AppointmentController::index (scope global + visibleInAgendaOf). */
    private function agendaDe(User $user): array
    {
        $this->actingAs($user);

        return Appointment::query()->visibleInAgendaOf($user)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_el_administrador_de_otro_establecimiento_no_ve_la_cita_en_su_agenda(): void
    {
        // La médica de A también trabaja en Z, así que cuenta entre los usuarios de Z.
        $this->medicaA->organizations()->attach($this->orgZ->id);
        $adminZ = $this->usuario('citas-admin-z-agenda', 'Administrador', $this->orgZ);
        $this->actingAs($adminZ)->getJson(route('clinical.appointments.show', $this->citaA->id))->assertForbidden();

        $this->assertNotContains((int) $this->citaA->id, $this->agendaDe($adminZ));
    }

    public function test_la_recepcion_de_otro_establecimiento_no_ve_la_cita_en_su_agenda(): void
    {
        $recepcionZ = $this->recepcionDeZEnElEquipo();

        $this->assertNotContains((int) $this->citaA->id, $this->agendaDe($recepcionZ));
    }

    public function test_la_agenda_del_establecimiento_sigue_mostrando_sus_citas(): void
    {
        $this->medicaA->organizations()->attach($this->orgZ->id);
        $adminA = $this->usuario('citas-admin-a-agenda', 'Administrador', $this->orgA);
        $recepcionA = $this->usuario('citas-recepcion-a-agenda', 'Recepción', $this->orgA);
        DB::table('doctor_team_members')->insert([
            'organization_id' => $this->orgA->id, 'principal_user_id' => $this->medicaA->id, 'member_user_id' => $recepcionA->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $bloqueo = $this->cita(['patient_id' => null, 'patient_name' => null, 'title' => 'Bloqueo ficticio']);
        $propia = Appointment::withoutGlobalScopes()->create([
            'user_id' => $recepcionA->id, 'doctor_id' => $this->doctorA->id, 'title' => 'Creada por recepción',
            'start' => now()->addDays(2)->setTime(9, 0), 'end' => now()->addDays(2)->setTime(9, 30),
            'status' => Appointment::STATUS_SCHEDULED,
        ]);

        foreach ([$adminA, $recepcionA] as $u) {
            $agenda = $this->agendaDe($u);
            $this->assertContains((int) $this->citaA->id, $agenda);
            $this->assertContains((int) $bloqueo->id, $agenda);
            $this->assertContains((int) $propia->id, $agenda);
        }
        $this->assertContains((int) $this->citaA->id, $this->agendaDe($this->medicaA));
    }

    // ── Los usos legítimos siguen funcionando ───────────────────────────────

    public function test_la_medica_y_el_administrador_de_su_establecimiento_abren_la_cita(): void
    {
        $adminA = $this->usuario('citas-admin-a', 'Administrador', $this->orgA);

        $this->actingAs($this->medicaA)->getJson(route('clinical.appointments.show', $this->citaA->id))->assertOk();
        $this->actingAs($adminA)->getJson(route('clinical.appointments.show', $this->citaA->id))
            ->assertOk()->assertJsonPath('id', $this->citaA->id);
    }

    public function test_la_asistente_del_equipo_abre_edita_y_borra_la_cita_de_su_medica(): void
    {
        $asistente = $this->usuario('citas-asistente-a', 'Asistente', $this->orgA);
        DB::table('doctor_team_members')->insert([
            'organization_id' => $this->orgA->id, 'principal_user_id' => $this->medicaA->id, 'member_user_id' => $asistente->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($asistente)->getJson(route('clinical.appointments.show', $this->citaA->id))->assertOk();
        $this->actingAs($asistente)->putJson(route('clinical.appointments.update', $this->citaA->id), ['title' => 'Reagendada'])
            ->assertOk();
        $this->actingAs($asistente)->deleteJson(route('clinical.appointments.destroy', $this->citaA->id))->assertOk();
        $this->assertFalse($this->sigue($this->citaA));
    }

    public function test_el_administrador_de_su_establecimiento_abre_un_bloqueo_de_horario_de_la_medica(): void
    {
        $bloqueo = $this->cita(['patient_id' => null, 'title' => 'Bloqueo ficticio']);
        $adminA = $this->usuario('citas-admin-a2', 'Administrador', $this->orgA);

        $this->actingAs($adminA)->getJson(route('clinical.appointments.show', $bloqueo->id))->assertOk();
    }

    public function test_super_admin_sigue_abriendo_citas_de_cualquier_establecimiento(): void
    {
        $super = $this->usuario('citas-super', 'Super Admin', $this->orgZ);

        $this->actingAs($super)->getJson(route('clinical.appointments.show', $this->citaA->id))->assertOk();
    }
}
