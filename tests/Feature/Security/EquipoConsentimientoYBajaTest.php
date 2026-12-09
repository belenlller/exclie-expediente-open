<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\DoctorTeamMember;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Equipo del médico, dos huecos (datos ficticios):
 *  - Invitar sin consentimiento: la médica A agregaba a la médica B de su establecimiento a «su equipo» sin que B
 *    aceptara; desde ese momento B veía a los pacientes de A y, cada vez que B abría a un paciente suyo, A quedaba como
 *    dueña de ese paciente. Ahora es una invitación pendiente que no da nada hasta que B acepta.
 *  - Baja que no quitaba acceso: quitar a alguien del equipo escribía role = 'self_only', fuera del ENUM de
 *    doctor_patient; en modo estricto el UPDATE fallaba, todo se revertía y el miembro se quedaba en el equipo con todo
 *    su acceso.
 * Además: aceptar no degrada a quien ya es titular de un paciente, aceptar y dar de baja escriben en bloque (no una
 * consulta por paciente) y dos invitaciones simultáneas a la misma persona no terminan en error 500.
 */
class EquipoConsentimientoYBajaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $medicaA;

    private User $medicaB;

    private User $medicoC;

    private Patient $pacienteA;

    private Patient $pacienteB;

    private Consultation $consultaDeA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        Permission::findOrCreate('ver consultas', 'web');
        Role::findOrCreate('Médico', 'web')->givePermissionTo('ver consultas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org Equipo', 'slug' => 'org-eq-'.uniqid(), 'status' => 'active']);
        $this->medicaA = $this->medico('eq-medica-a');
        $this->medicaB = $this->medico('eq-medica-b');
        $this->medicoC = $this->medico('eq-medico-c');

        $this->pacienteA = $this->pacienteDe($this->medicaA);
        $this->pacienteB = $this->pacienteDe($this->medicaB);

        $doctorA = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->medicaA->id]);
        $this->consultaDeA = Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->pacienteA->id,
            'doctor_id' => $doctorA->id, 'created_by_user_id' => $this->medicaA->id,
        ]);
    }

    private function medico(string $alias): User
    {
        $u = User::factory()->create([
            'email' => "{$alias}@example.test", 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $this->org->id,
        ]);
        $u->assignRole('Médico');
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function pacienteDe(User $titular): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $titular->id]);
        $p->doctors()->attach($titular->id, [
            'role' => 'owner', 'permissions' => json_encode(['view_all_consultations' => true]), 'access_granted_at' => now(),
        ]);

        return $p;
    }

    private function pivote(Patient $p, User $u): ?object
    {
        return DB::table('doctor_patient')->where('patient_id', $p->id)->where('user_id', $u->id)->first();
    }

    private function fila(): ?DoctorTeamMember
    {
        return DoctorTeamMember::where('principal_user_id', $this->medicaA->id)
            ->where('member_user_id', $this->medicaB->id)->first();
    }

    private function invitarA_B(): DoctorTeamMember
    {
        $this->actingAs($this->medicaA)
            ->post(route('v2.team.store'), ['email' => $this->medicaB->email])
            ->assertSessionHasNoErrors();

        return $this->fila();
    }

    /** B ya está en el equipo de A con acceso completo, como lo dejaba el alta anterior o una invitación aceptada. */
    private function equipoActivo(): void
    {
        DB::table('doctor_team_members')->insert([
            'organization_id' => $this->org->id, 'principal_user_id' => $this->medicaA->id,
            'member_user_id' => $this->medicaB->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->pacienteA->grantAccessTo($this->medicaB, 'guest', ['view_all_consultations' => true], 'Fixture', $this->medicaA->id);
    }

    private function puedeVerConsultaDeA(User $u): bool
    {
        auth()->forgetGuards();
        $this->actingAs($u);

        return $u->fresh()->can('view', Consultation::withoutGlobalScopes()->findOrFail($this->consultaDeA->id));
    }

    // ── Invitar sin consentimiento ya no da acceso ──────────────────────────

    public function test_invitar_no_le_da_al_invitado_los_pacientes_de_quien_invita(): void
    {
        $fila = $this->invitarA_B();

        $this->assertSame('pending', $fila?->status);
        $this->assertNull($this->pivote($this->pacienteA, $this->medicaB));
        $this->actingAs($this->medicaB);
        $this->assertFalse(Patient::visibleTo($this->medicaB)->whereKey($this->pacienteA->id)->exists());
    }

    public function test_mientras_no_acepte_quien_invita_no_queda_como_duena_de_los_pacientes_que_abre_la_invitada(): void
    {
        $this->invitarA_B();

        $this->actingAs($this->medicaB)->get(route('v2.patients.show', $this->pacienteB))->assertOk();

        $this->assertNull($this->pivote($this->pacienteB, $this->medicaA));
    }

    public function test_nadie_mas_acepta_la_invitacion_por_la_invitada(): void
    {
        $fila = $this->invitarA_B();

        foreach ([$this->medicoC, $this->medicaA] as $otro) {
            $this->actingAs($otro)->post(route('v2.team.accept', $fila->id))->assertSessionHasErrors('invitation');
        }

        $this->assertSame('pending', $this->fila()->status);
        $this->assertNull($this->pivote($this->pacienteA, $this->medicaB));
    }

    // ── Quitar del equipo sí quita el acceso ────────────────────────────────

    public function test_quitar_del_equipo_saca_al_miembro_y_le_quita_las_consultas_que_no_escribio(): void
    {
        $this->equipoActivo();
        $this->assertTrue($this->puedeVerConsultaDeA($this->medicaB));

        $this->actingAs($this->medicaA)->delete(route('v2.team.destroy', $this->medicaB))
            ->assertSessionHasNoErrors()->assertRedirect(route('v2.team.index'));

        $this->assertSame('removed', $this->fila()->status);
        $this->assertNotNull($this->fila()->removed_at);

        $pivote = $this->pivote($this->pacienteA, $this->medicaB);
        $this->assertSame('guest', $pivote->role);
        $this->assertFalse(json_decode($pivote->permissions, true)['view_all_consultations']);
        $this->assertFalse($this->puedeVerConsultaDeA($this->medicaB));

        $this->assertDatabaseHas('patient_access_logs', [
            'patient_id' => $this->pacienteA->id, 'doctor_user_id' => $this->medicaB->id, 'action' => 'permissions_updated',
        ]);
    }

    public function test_quitado_del_equipo_se_le_puede_volver_a_invitar(): void
    {
        $this->equipoActivo();
        $this->actingAs($this->medicaA)->delete(route('v2.team.destroy', $this->medicaB));

        $this->actingAs($this->medicaA)->post(route('v2.team.store'), ['email' => $this->medicaB->email])
            ->assertSessionHasNoErrors();

        $this->assertSame('pending', $this->fila()->status);
        $this->assertSame(1, DoctorTeamMember::where('principal_user_id', $this->medicaA->id)->count());
    }

    // ── Aceptar no degrada a una titular ────────────────────────────────────

    private function aceptar(): void
    {
        $this->actingAs($this->medicaB)->post(route('v2.team.accept', $this->fila()->id))->assertSessionHasNoErrors();
    }

    public function test_al_quitar_reinvitar_y_aceptar_la_titular_sigue_siendo_titular_de_su_paciente_compartido(): void
    {
        // Paciente del que las dos son titulares.
        $compartido = $this->pacienteDe($this->medicaA);
        $compartido->doctors()->attach($this->medicaB->id, [
            'role' => 'owner', 'permissions' => json_encode(['view_all_consultations' => true]),
            'notes' => 'Titular propia', 'access_granted_at' => now(),
        ]);

        $this->invitarA_B();
        $this->aceptar();
        $this->assertSame('owner', $this->pivote($compartido, $this->medicaB)->role);

        $this->actingAs($this->medicaA)->delete(route('v2.team.destroy', $this->medicaB))->assertSessionHasNoErrors();
        $this->invitarA_B();
        $this->aceptar();

        $pivote = $this->pivote($compartido, $this->medicaB);
        $this->assertSame('owner', $pivote->role);
        $this->assertSame('Titular propia', $pivote->notes);
        $this->assertTrue(json_decode($pivote->permissions, true)['view_all_consultations']);
    }

    public function test_al_volver_a_aceptar_la_fila_de_invitada_recupera_ver_todo_sin_perder_sus_datos(): void
    {
        $this->invitarA_B();
        $this->aceptar();
        $this->actingAs($this->medicaA)->delete(route('v2.team.destroy', $this->medicaB));
        $this->assertFalse(json_decode($this->pivote($this->pacienteA, $this->medicaB)->permissions, true)['view_all_consultations']);
        $notas = $this->pivote($this->pacienteA, $this->medicaB)->notes;

        $this->invitarA_B();
        $this->aceptar();

        $pivote = $this->pivote($this->pacienteA, $this->medicaB);
        $this->assertSame('guest', $pivote->role);
        $this->assertSame($notas, $pivote->notes);
        $this->assertTrue(json_decode($pivote->permissions, true)['view_all_consultations']);
        $this->assertTrue($this->puedeVerConsultaDeA($this->medicaB));
    }

    // ── Aceptar y dar de baja no hacen una consulta por paciente ────────────

    /** Principal con $n pacientes propios: uno compartido como titular con la invitada y uno donde ella ya es invitada. */
    private function principalConPacientes(User $principal, User $invitada, int $n): array
    {
        $pacientes = collect(range(1, $n))->map(fn () => $this->pacienteDe($principal));
        $pacientes[0]->doctors()->attach($invitada->id, ['role' => 'owner', 'permissions' => json_encode(['view_all_consultations' => true]), 'access_granted_at' => now()]);
        $pacientes[1]->doctors()->attach($invitada->id, ['role' => 'guest', 'permissions' => json_encode(['view_all_consultations' => false, 'otra' => 1]), 'access_granted_at' => now()]);

        return $pacientes->all();
    }

    /** Cuántas consultas hace aceptar y cuántas dar de baja, llamando al servicio como lo hace el controlador. */
    private function consultasDeAceptarYQuitar(User $principal, User $invitada): array
    {
        $service = app(\App\Domain\Clinical\Services\DoctorTeamService::class);
        $this->actingAs($principal);
        $invitacion = $service->addMember($principal, $invitada);

        $this->actingAs($invitada);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $service->acceptInvitation($invitada, $invitacion);
        $alAceptar = count(DB::getQueryLog());

        $this->actingAs($principal);
        DB::flushQueryLog();
        $service->removeMember($principal, $invitada);
        $alQuitar = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$alAceptar, $alQuitar];
    }

    public function test_aceptar_y_quitar_no_crecen_con_el_numero_de_pacientes(): void
    {
        $this->principalConPacientes($this->medicaA, $this->medicaB, 4);
        $grande = $this->medico('eq-principal-grande');
        $invitadaGrande = $this->medico('eq-invitada-grande');
        $this->principalConPacientes($grande, $invitadaGrande, 40);

        [$aceptarChico, $quitarChico] = $this->consultasDeAceptarYQuitar($this->medicaA, $this->medicaB);
        [$aceptarGrande, $quitarGrande] = $this->consultasDeAceptarYQuitar($grande, $invitadaGrande);

        $this->assertSame($aceptarChico, $aceptarGrande, "Aceptar: {$aceptarChico} consultas con 5 pacientes y {$aceptarGrande} con 40.");
        $this->assertSame($quitarChico, $quitarGrande, "Quitar: {$quitarChico} consultas con 5 pacientes y {$quitarGrande} con 40.");
    }

    public function test_en_bloque_cada_paciente_queda_como_debe_al_aceptar_y_al_quitar(): void
    {
        $principal = $this->medico('eq-principal-bloque');
        $invitada = $this->medico('eq-invitada-bloque');
        $pacientes = $this->principalConPacientes($principal, $invitada, 25);
        $service = app(\App\Domain\Clinical\Services\DoctorTeamService::class);

        $this->actingAs($principal);
        $invitacion = $service->addMember($principal, $invitada);
        $this->actingAs($invitada);
        $service->acceptInvitation($invitada, $invitacion);

        $this->assertSame('owner', $this->pivote($pacientes[0], $invitada)->role);
        $existente = $this->pivote($pacientes[1], $invitada);
        $this->assertSame('guest', $existente->role);
        $this->assertSame(['view_all_consultations' => true, 'otra' => 1], json_decode($existente->permissions, true));
        foreach (array_slice($pacientes, 2) as $p) {
            $fila = $this->pivote($p, $invitada);
            $this->assertSame('guest', $fila->role);
            $this->assertTrue(json_decode($fila->permissions, true)['view_all_consultations']);
            $this->assertSame((int) $principal->id, (int) $fila->granted_by_user_id);
        }
        $this->assertSame(23, DB::table('patient_access_logs')->where('doctor_user_id', $invitada->id)->where('action', 'granted')->count());

        $this->actingAs($principal);
        $service->removeMember($principal, $invitada);

        $this->assertSame('owner', $this->pivote($pacientes[0], $invitada)->role);
        $this->assertTrue(json_decode($this->pivote($pacientes[0], $invitada)->permissions, true)['view_all_consultations']);
        foreach (array_slice($pacientes, 1) as $p) {
            $fila = $this->pivote($p, $invitada);
            $this->assertSame('guest', $fila->role);
            $this->assertFalse(json_decode($fila->permissions, true)['view_all_consultations']);
        }
        $this->assertSame(24, DB::table('patient_access_logs')->where('doctor_user_id', $invitada->id)
            ->where('action', 'permissions_updated')->where('notes', 'like', 'Acceso reducido%')->count());
    }

    // ── Dos invitaciones simultáneas no dan 500 ─────────────────────────────

    public function test_si_otra_invitacion_igual_entra_al_mismo_tiempo_responde_ya_invitado_y_no_500(): void
    {
        // Simula la carrera: justo antes de insertar, otra petición ya insertó la misma pareja.
        DoctorTeamMember::creating(function (DoctorTeamMember $nueva) {
            DB::table('doctor_team_members')->insert([
                'organization_id' => $nueva->organization_id, 'principal_user_id' => $nueva->principal_user_id,
                'member_user_id' => $nueva->member_user_id, 'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $respuesta = $this->actingAs($this->medicaA)->post(route('v2.team.store'), ['email' => $this->medicaB->email]);

        $respuesta->assertRedirect();
        $respuesta->assertSessionHasErrors('email');
    }

    // ── Los usos legítimos siguen funcionando ───────────────────────────────

    public function test_al_aceptar_la_invitada_ve_los_pacientes_y_el_equipo_funciona_como_antes(): void
    {
        $fila = $this->invitarA_B();

        $this->actingAs($this->medicaB)->post(route('v2.team.accept', $fila->id))
            ->assertSessionHasNoErrors()->assertRedirect(route('v2.team.index'));

        $this->assertSame('active', $this->fila()->status);
        $pivote = $this->pivote($this->pacienteA, $this->medicaB);
        $this->assertSame('guest', $pivote->role);
        $this->assertTrue(json_decode($pivote->permissions, true)['view_all_consultations']);
        $this->assertTrue($this->puedeVerConsultaDeA($this->medicaB));

        // Con el equipo aceptado, lo que abre B queda también con A, como siempre.
        $this->actingAs($this->medicaB)->get(route('v2.patients.show', $this->pacienteB))->assertOk();
        $this->assertSame('owner', $this->pivote($this->pacienteB, $this->medicaA)?->role);
    }

    public function test_la_invitada_puede_rechazar_y_despues_se_le_puede_volver_a_invitar(): void
    {
        $fila = $this->invitarA_B();

        $this->actingAs($this->medicaB)->post(route('v2.team.decline', $fila->id))->assertSessionHasNoErrors();

        $this->assertSame('declined', $this->fila()->status);
        $this->assertNull($this->pivote($this->pacienteA, $this->medicaB));

        $this->invitarA_B();
        $this->assertSame('pending', $this->fila()->status);
    }

    public function test_quien_invita_puede_cancelar_la_invitacion(): void
    {
        $this->invitarA_B();

        $this->actingAs($this->medicaA)->delete(route('v2.team.destroy', $this->medicaB))->assertSessionHasNoErrors();

        $this->assertSame('removed', $this->fila()->status);
        $this->actingAs($this->medicaB)->post(route('v2.team.accept', $this->fila()->id))->assertSessionHasErrors('invitation');
        $this->assertNull($this->pivote($this->pacienteA, $this->medicaB));
    }

    public function test_invitar_dos_veces_avisa_que_ya_esta_invitada(): void
    {
        $this->invitarA_B();

        $this->actingAs($this->medicaA)->post(route('v2.team.store'), ['email' => $this->medicaB->email])
            ->assertSessionHasErrors(['email' => 'Ya invitaste a este médico; falta que acepte desde «Mi Equipo».']);
    }

    public function test_la_pantalla_muestra_la_invitacion_a_las_dos_y_la_invitada_recibe_aviso(): void
    {
        $fila = $this->invitarA_B();

        $this->actingAs($this->medicaB)->get(route('v2.team.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('V2/Team/Index')
                ->has('pendingReceived', 1)
                ->where('pendingReceived.0.id', $fila->id)
                ->where('pendingReceived.0.principal.id', $this->medicaA->id)
                ->has('members', 0));

        $this->actingAs($this->medicaA)->get(route('v2.team.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('pendingSent', 1)
                ->where('pendingSent.0.member.id', $this->medicaB->id)
                ->where('teamSize', 0));

        $this->assertDatabaseHas('messages', [
            'sender_id' => $this->medicaA->id, 'receiver_id' => $this->medicaB->id, 'subject' => 'Invitación a un equipo médico',
        ]);
    }
}
