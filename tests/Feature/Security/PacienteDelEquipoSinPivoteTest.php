<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * R1 de la revisión independiente de prog/acceso-urgente (2026-11-28): la barrera de consultas debe aceptar al
 * paciente que DoctorPatientScope ya le muestra a la asistente o enfermera del equipo por su regla «b»: creado por un
 * principal activo del usuario, sin ninguna fila en doctor_patient. Y nada más: ni vínculo quitado o inactivo, ni
 * médico de otro equipo, ni paciente de su médica en otro establecimiento. Datos ficticios.
 */
class PacienteDelEquipoSinPivoteTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $medicaA;

    private User $medicoA2;

    private User $asistA;

    private User $enfA;

    private Doctor $docA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['Médico', 'Asistente', 'Enfermería'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        foreach (['crear consulta', 'ver consultas'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        foreach (['Médico', 'Asistente', 'Enfermería'] as $rol) {
            Role::findByName($rol, 'web')->givePermissionTo(['crear consulta', 'ver consultas']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'r1-a-'.uniqid(), 'status' => 'active']);
        $this->orgB = Organization::create(['name' => 'Org B', 'slug' => 'r1-b-'.uniqid(), 'status' => 'active']);

        $this->medicaA = $this->usuario('r1-medica-a', 'Médico', $this->orgA);
        $this->medicoA2 = $this->usuario('r1-medico-a2', 'Médico', $this->orgA);
        $this->asistA = $this->usuario('r1-asist-a', 'Asistente', $this->orgA);
        $this->enfA = $this->usuario('r1-enf-a', 'Enfermería', $this->orgA);

        $this->docA = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicaA->id]);
        Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicoA2->id]);

        $this->vinculo($this->medicaA, $this->asistA);
        $this->vinculo($this->medicaA, $this->enfA);
    }

    // ── La asistente y la enfermera guardan en el paciente sin pivote de su médica ─────────────

    public function test_la_asistente_guarda_por_la_ruta_del_paciente(): void
    {
        $paciente = $this->pacienteSinPivote($this->orgA, $this->medicaA);

        $this->actingAs($this->asistA)
            ->post(route('v2.patients.consultations.store', $paciente), $this->datos(['doctor_id' => $this->docA->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(1, $this->consultasDe($paciente));
    }

    public function test_la_asistente_guarda_desde_la_lista_general(): void
    {
        $paciente = $this->pacienteSinPivote($this->orgA, $this->medicaA);

        $this->actingAs($this->asistA)
            ->post(route('v2.consultations.store'), $this->datos(['patient_id' => $paciente->id, 'doctor_id' => $this->docA->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(1, $this->consultasDe($paciente));
    }

    public function test_la_asistente_abre_el_borrador_del_dictado(): void
    {
        $paciente = $this->pacienteSinPivote($this->orgA, $this->medicaA);

        $this->actingAs($this->asistA)
            ->postJson(route('v2.consultations.draft'), ['patient_id' => $paciente->id, 'doctor_id' => $this->docA->id])
            ->assertOk()
            ->assertJsonStructure(['consultation_id']);

        $this->assertSame(1, $this->consultasDe($paciente));
    }

    public function test_la_enfermera_guarda_y_la_action_acepta_sin_sesion(): void
    {
        $paciente = $this->pacienteSinPivote($this->orgA, $this->medicaA);

        $this->actingAs($this->enfA)
            ->post(route('v2.patients.consultations.store', $paciente), $this->datos(['doctor_id' => $this->docA->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        // Segunda barrera (Residente, MCP, trabajos): la Action con la asistente como creadora.
        auth()->logout();
        app(CreateConsultationAction::class)->execute($this->dto($paciente->id, $this->asistA->id));

        $this->assertSame(2, $this->consultasDe($paciente));
    }

    // ── Y nada más ──────────────────────────────────────────────────────────

    public function test_rechaza_paciente_de_un_medico_del_que_ya_no_es_miembro(): void
    {
        $paciente = $this->pacienteSinPivote($this->orgA, $this->medicaA);
        DB::table('doctor_team_members')->where('member_user_id', $this->asistA->id)
            ->update(['status' => 'removed', 'removed_at' => now()]);

        $this->assertRechazadoPorLosTresCaminos($paciente);
    }

    public function test_rechaza_paciente_de_su_medico_con_vinculo_inactivo(): void
    {
        $paciente = $this->pacienteSinPivote($this->orgA, $this->medicaA);

        // Dos formas de vínculo no activo: estado distinto de «active», o «active» con removed_at puesto.
        foreach ([['status' => 'inactive', 'removed_at' => null], ['status' => 'active', 'removed_at' => now()]] as $estado) {
            DB::table('doctor_team_members')->where('member_user_id', $this->asistA->id)->update($estado);
            $this->assertRechazadoPorLosTresCaminos($paciente);
        }
    }

    public function test_rechaza_paciente_de_un_medico_de_otro_equipo(): void
    {
        // El médico A2 es del mismo establecimiento, pero la asistente no está en su equipo.
        $paciente = $this->pacienteSinPivote($this->orgA, $this->medicoA2);

        $this->assertRechazadoPorLosTresCaminos($paciente);
    }

    public function test_rechaza_paciente_de_su_medica_en_otro_establecimiento(): void
    {
        // La médica y la asistente también pertenecen a B, pero la asistente está trabajando en A.
        $this->medicaA->organizations()->attach($this->orgB->id);
        $this->asistA->organizations()->attach($this->orgB->id);
        $paciente = $this->pacienteSinPivote($this->orgB, $this->medicaA);

        $this->assertRechazadoPorLosTresCaminos($paciente);
    }

    // ── Ayudantes ───────────────────────────────────────────────────────────

    /**
     * Ruta del paciente, lista general, borrador del dictado y la Action: ninguno deja consulta.
     */
    private function assertRechazadoPorLosTresCaminos(Patient $paciente): void
    {
        $asistente = $this->asistA->fresh();

        $ruta = $this->actingAs($asistente)
            ->post(route('v2.patients.consultations.store', $paciente), $this->datos(['doctor_id' => $this->docA->id]));
        $this->assertTrue(
            in_array($ruta->status(), [302, 403, 404], true) && ($ruta->status() !== 302 || session('errors')?->has('patient_id')),
            'Ruta del paciente: respondió '.$ruta->status().' sin error en patient_id'
        );

        $this->actingAs($asistente)
            ->post(route('v2.consultations.store'), $this->datos(['patient_id' => $paciente->id, 'doctor_id' => $this->docA->id]))
            ->assertSessionHasErrors(['patient_id' => ConsultationAccessGuard::PATIENT_NOT_VISIBLE]);

        $this->actingAs($asistente)
            ->postJson(route('v2.consultations.draft'), ['patient_id' => $paciente->id])
            ->assertNotFound();

        auth()->logout();
        try {
            app(CreateConsultationAction::class)->execute($this->dto($paciente->id, $asistente->id));
            $this->fail('La Action aceptó al paciente');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('patient_id', $e->errors());
        }

        $this->assertSame(0, $this->consultasDe($paciente));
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

    /** Paciente «huérfano»: lo creó el médico y no tiene ninguna fila en doctor_patient. */
    private function pacienteSinPivote(Organization $org, User $creador): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $creador->id]);
        $this->assertFalse(DB::table('doctor_patient')->where('patient_id', $p->id)->exists());

        return $p;
    }

    private function vinculo(User $principal, User $miembro): void
    {
        DB::table('doctor_team_members')->insert([
            'organization_id' => $this->orgA->id, 'principal_user_id' => $principal->id, 'member_user_id' => $miembro->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function consultasDe(Patient $p): int
    {
        return Consultation::withoutGlobalScopes()->where('patient_id', $p->id)->count();
    }

    private function datos(array $extra = []): array
    {
        return $extra + ['consulted_at' => now()->format('Y-m-d H:i:s'), 'reason' => 'Consulta ficticia'];
    }

    private function dto(int $patientId, int $userId): ConsultationDTO
    {
        return new ConsultationDTO(
            organizationId: $this->orgA->id, patientId: $patientId, createdByUserId: $userId, doctorId: $this->docA->id,
            serviceId: null, consultedAt: now()->toDateTimeString(), visitKind: null, clinicOrHospital: null,
            consultCharge: null, pulse: null, bpSystolic: null, bpDiastolic: null, respiratoryRate: null,
            temperatureC: null, oxygenSaturation: null, glucoseMgDl: null, weightKg: null, heightM: null, bmi: null,
            reason: 'Ficticia', subjective: null, objective: null, assessment: null, plan: null, extraNotes: null,
            reviewOfSystems: null, physicalExam: null, specialtyCode: null, specialtyData: null,
            specialtyVisualData: null, medicalNotes: null,
        );
    }
}
