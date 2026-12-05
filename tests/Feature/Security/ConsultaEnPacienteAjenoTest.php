<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Mcp\Servers\EmrServer;
use App\Mcp\Tools\Emr\CreateConsultationTool;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * H1 y H13 de la revisión de acceso del 2026-11-28: crear una consulta en el expediente de un paciente ajeno, o con
 * un médico titular de otro establecimiento. Antes bastaba con que los ids existieran en cualquier establecimiento, y
 * el registro de médicos es abierto. Datos ficticios.
 *
 * Establecimiento A: la médica A (titular y creadora de su paciente) y su ficha de médico; una cita de ese paciente.
 * Establecimiento Z: un médico que se registró solo, con su propio paciente y su propia ficha.
 */
class ConsultaEnPacienteAjenoTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgZ;

    private User $medicaA;

    private User $medicoZ;

    private Doctor $doctorA;

    private Doctor $doctorZ;

    private Patient $pacienteA;

    private Patient $pacienteZ;

    private Appointment $citaA;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['Médico', 'Asistente'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        Permission::findOrCreate('editar consulta', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('editar consulta');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-'.uniqid(), 'status' => 'active']);
        $this->orgZ = Organization::create(['name' => 'Org Z', 'slug' => 'org-z-'.uniqid(), 'status' => 'active']);

        $this->medicaA = $this->usuario('h1-medica-a', 'Médico', $this->orgA);
        $this->medicoZ = $this->usuario('h1-medico-z', 'Médico', $this->orgZ);

        $this->doctorA = Doctor::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $this->medicaA->id]);
        $this->doctorZ = Doctor::factory()->create(['organization_id' => $this->orgZ->id, 'user_id' => $this->medicoZ->id]);

        $this->pacienteA = $this->paciente($this->orgA, $this->medicaA);
        $this->pacienteZ = $this->paciente($this->orgZ, $this->medicoZ);

        $this->citaA = Appointment::withoutGlobalScopes()->create([
            'user_id' => $this->medicaA->id,
            'doctor_id' => $this->doctorA->id,
            'patient_id' => $this->pacienteA->id,
            'title' => 'Control',
            'start' => now()->addHour(),
            'end' => now()->addHours(2),
            'status' => Appointment::STATUS_SCHEDULED,
        ]);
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

    private function consultasDe(Patient $p): int
    {
        return Consultation::withoutGlobalScopes()->where('patient_id', $p->id)->count();
    }

    private function datos(array $extra = []): array
    {
        return $extra + ['consulted_at' => now()->format('Y-m-d H:i:s'), 'reason' => 'Consulta ficticia'];
    }

    // ── El atacante ya no puede ─────────────────────────────────────────────

    public function test_h1_no_se_crea_consulta_en_paciente_de_otro_establecimiento(): void
    {
        $this->actingAs($this->medicoZ)
            ->post(route('v2.consultations.store'), $this->datos([
                'patient_id' => $this->pacienteA->id,
                'diagnoses' => [['code' => 'J00', 'description' => 'Rinofaringitis']],
            ]))
            ->assertSessionHasErrors(['patient_id' => ConsultationAccessGuard::PATIENT_NOT_VISIBLE]);

        $this->assertSame(0, $this->consultasDe($this->pacienteA));
    }

    public function test_h1_no_se_crea_consulta_en_paciente_del_mismo_establecimiento_sin_acceso(): void
    {
        $medicoC = $this->usuario('h1-medico-c', 'Médico', $this->orgA); // sin pivote con el paciente

        $this->actingAs($medicoC)
            ->post(route('clinical.consultations.store'), $this->datos(['patient_id' => $this->pacienteA->id]))
            ->assertSessionHasErrors(['patient_id' => ConsultationAccessGuard::PATIENT_NOT_VISIBLE]);

        $this->assertSame(0, $this->consultasDe($this->pacienteA));
    }

    public function test_h1_el_mensaje_no_distingue_paciente_inexistente_de_ajeno(): void
    {
        $this->actingAs($this->medicoZ)
            ->post(route('v2.consultations.store'), $this->datos(['patient_id' => 999999]))
            ->assertSessionHasErrors(['patient_id' => ConsultationAccessGuard::PATIENT_NOT_VISIBLE]);
    }

    public function test_h1_guardar_sin_paciente_da_error_de_validacion_y_no_500(): void
    {
        $this->actingAs($this->medicaA)
            ->from(route('v2.consultations.create'))
            ->post(route('v2.consultations.store'), $this->datos())
            ->assertRedirect(route('v2.consultations.create'))
            ->assertSessionHasErrors(['patient_id' => ConsultationAccessGuard::PATIENT_REQUIRED]);

        $this->assertSame(0, Consultation::withoutGlobalScopes()->count());
    }

    public function test_h1_no_se_liga_ni_se_cierra_la_cita_de_otro_establecimiento(): void
    {
        // Con su propio paciente, pero con la cita real de otro establecimiento.
        $this->actingAs($this->medicoZ)
            ->post(route('v2.consultations.store'), $this->datos([
                'patient_id' => $this->pacienteZ->id,
                'appointment_id' => $this->citaA->id,
            ]))
            ->assertSessionHasErrors(['appointment_id' => ConsultationAccessGuard::APPOINTMENT_OTHER_ORG]);

        $cita = Appointment::withoutGlobalScopes()->findOrFail($this->citaA->id);
        $this->assertNull($cita->consultation_id);
        $this->assertSame(Appointment::STATUS_SCHEDULED, $cita->status);
        $this->assertSame(0, $this->consultasDe($this->pacienteZ));
    }

    public function test_h13_no_se_crea_consulta_con_medico_de_otro_establecimiento(): void
    {
        $this->actingAs($this->medicoZ)
            ->post(route('v2.consultations.store'), $this->datos([
                'patient_id' => $this->pacienteZ->id,
                'doctor_id' => $this->doctorA->id,
            ]))
            ->assertSessionHasErrors(['doctor_id' => ConsultationAccessGuard::DOCTOR_OTHER_ORG]);

        $this->assertSame(0, Consultation::withoutGlobalScopes()->where('doctor_id', $this->doctorA->id)->count());
    }

    public function test_h13_la_edicion_no_reasigna_el_titular_a_un_medico_de_otro_establecimiento(): void
    {
        $consulta = $this->consultaDeA();

        $this->actingAs($this->medicaA)
            ->put(route('v2.consultations.update', $consulta), [
                'patient_id' => $this->pacienteA->id, 'doctor_id' => $this->doctorZ->id, 'plan' => 'PLAN',
            ])
            ->assertSessionHasErrors(['doctor_id' => ConsultationAccessGuard::DOCTOR_OTHER_ORG]);

        $this->assertSame($this->doctorA->id, (int) Consultation::withoutGlobalScopes()->findOrFail($consulta->id)->doctor_id);
    }

    public function test_h1_la_edicion_no_cambia_la_consulta_a_un_paciente_ajeno(): void
    {
        $consulta = $this->consultaDeA();
        $notasZ = $this->pacienteZ->medical_notes;

        $this->actingAs($this->medicaA)
            ->put(route('v2.consultations.update', $consulta), [
                'patient_id' => $this->pacienteZ->id, 'plan' => 'PLAN', 'medical_notes' => 'NOTA FICTICIA',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->pacienteA->id, (int) Consultation::withoutGlobalScopes()->findOrFail($consulta->id)->patient_id);
        $this->assertSame($notasZ, Patient::withoutGlobalScopes()->findOrFail($this->pacienteZ->id)->medical_notes);
        $this->assertSame(0, $this->consultasDe($this->pacienteZ));
    }

    public function test_h13_el_borrador_del_dictado_no_acepta_medico_de_otro_establecimiento(): void
    {
        $this->actingAs($this->medicoZ)
            ->postJson(route('v2.consultations.draft'), ['patient_id' => $this->pacienteZ->id, 'doctor_id' => $this->doctorA->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['doctor_id' => ConsultationAccessGuard::DOCTOR_OTHER_ORG]);

        $this->assertSame(0, $this->consultasDe($this->pacienteZ));
    }

    public function test_h1_el_borrador_del_dictado_no_acepta_paciente_de_otro_establecimiento(): void
    {
        $this->actingAs($this->medicoZ)
            ->postJson(route('v2.consultations.draft'), ['patient_id' => $this->pacienteA->id])
            ->assertNotFound();

        $this->assertSame(0, $this->consultasDe($this->pacienteA));
    }

    public function test_h1_mcp_no_crea_consulta_en_paciente_de_otro_establecimiento_aunque_tenga_pivote(): void
    {
        // El médico Z quedó como invitado del paciente A (acceso compartido): no por eso escribe desde su establecimiento.
        $this->pacienteA->doctors()->attach($this->medicoZ->id, ['role' => 'guest', 'access_granted_at' => now()]);

        $respuesta = EmrServer::actingAs($this->medicoZ)
            ->tool(CreateConsultationTool::class, ['patient_id' => $this->pacienteA->id, 'reason' => 'Ficticia']);

        // El mensaje exacto: que no pase por una falla ajena a la regla.
        $this->assertSame(['Paciente no encontrado.'], $this->erroresMcp($respuesta));

        $this->assertSame(0, $this->consultasDe($this->pacienteA));
    }

    public function test_h1_la_action_rechaza_paciente_ajeno_aunque_no_pase_por_el_form_request(): void
    {
        $this->expectException(ValidationException::class);

        try {
            app(CreateConsultationAction::class)->execute($this->dto($this->orgZ->id, $this->pacienteA->id, $this->medicoZ->id));
        } finally {
            $this->assertSame(0, $this->consultasDe($this->pacienteA));
        }
    }

    public function test_h13_la_action_rechaza_medico_de_otro_establecimiento(): void
    {
        $this->expectException(ValidationException::class);

        app(CreateConsultationAction::class)->execute(
            $this->dto($this->orgZ->id, $this->pacienteZ->id, $this->medicoZ->id, doctorId: $this->doctorA->id),
        );
    }

    // ── Los usos legítimos siguen funcionando ───────────────────────────────

    public function test_la_medica_crea_consulta_en_su_paciente_con_su_cita(): void
    {
        $this->actingAs($this->medicaA)
            ->post(route('v2.consultations.store'), $this->datos([
                'patient_id' => $this->pacienteA->id,
                'doctor_id' => $this->doctorA->id,
                'appointment_id' => $this->citaA->id,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $consulta = Consultation::withoutGlobalScopes()->where('patient_id', $this->pacienteA->id)->sole();
        $this->assertSame($this->doctorA->id, (int) $consulta->doctor_id);
        $this->assertSame($consulta->id, (int) Appointment::withoutGlobalScopes()->findOrFail($this->citaA->id)->consultation_id);
    }

    public function test_la_asistente_del_equipo_crea_consulta_en_el_paciente_de_su_medica(): void
    {
        $asistente = $this->usuario('h1-asistente-a', 'Asistente', $this->orgA);
        \DB::table('doctor_team_members')->insert([
            'organization_id' => $this->orgA->id, 'principal_user_id' => $this->medicaA->id,
            'member_user_id' => $asistente->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($asistente)
            ->post(route('v2.patients.consultations.store', $this->pacienteA), $this->datos(['doctor_id' => $this->doctorA->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(1, $this->consultasDe($this->pacienteA));
    }

    public function test_medico_con_ficha_en_otro_establecimiento_que_tambien_trabaja_aqui_sigue_creando(): void
    {
        // Su ficha de médico está en Z, pero es miembro real de A y ahí atiende a este paciente.
        $this->medicoZ->organizations()->attach($this->orgA->id);
        $this->medicoZ->forceFill(['current_organization_id' => $this->orgA->id])->save();
        $this->pacienteA->doctors()->attach($this->medicoZ->id, ['role' => 'guest', 'access_granted_at' => now()]);

        $this->actingAs($this->medicoZ->fresh())
            ->post(route('v2.consultations.store'), $this->datos(['patient_id' => $this->pacienteA->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $consulta = Consultation::withoutGlobalScopes()->where('patient_id', $this->pacienteA->id)->sole();
        $this->assertSame($this->orgA->id, (int) $consulta->organization_id);
        $this->assertSame($this->doctorZ->id, (int) $consulta->doctor_id);
    }

    public function test_la_edicion_respeta_el_titular_heredado_si_no_cambia(): void
    {
        // Consulta vieja con el titular apuntando a una ficha de otro establecimiento (dato heredado).
        $consulta = $this->consultaDeA(doctorId: $this->doctorZ->id);

        $this->actingAs($this->medicaA)
            ->put(route('v2.consultations.update', $consulta), [
                'patient_id' => $this->pacienteA->id, 'doctor_id' => $this->doctorZ->id, 'plan' => 'PLAN CORREGIDO',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('PLAN CORREGIDO', Consultation::withoutGlobalScopes()->findOrFail($consulta->id)->plan);
    }

    public function test_la_medica_dicta_en_su_paciente(): void
    {
        // La herramienta MCP create-consultation no se prueba en el caso legítimo: falla antes de guardar por un
        // defecto previo, ajeno a este cambio ((float) sobre Stringable en CreateConsultationTool).
        $this->actingAs($this->medicaA)
            ->postJson(route('v2.consultations.draft'), ['patient_id' => $this->pacienteA->id, 'doctor_id' => $this->doctorA->id])
            ->assertOk()
            ->assertJsonStructure(['consultation_id']);

        $this->assertSame(1, $this->consultasDe($this->pacienteA));
    }

    // ── Ayudantes ───────────────────────────────────────────────────────────

    /** @return array<int, string> */
    private function erroresMcp(\Laravel\Mcp\Server\Testing\TestResponse $respuesta): array
    {
        return (fn () => $this->errors())->call($respuesta);
    }

    private function consultaDeA(?int $doctorId = null): Consultation
    {
        return Consultation::withoutGlobalScopes()->create(Consultation::factory()->raw([
            'organization_id' => $this->orgA->id,
            'patient_id' => $this->pacienteA->id,
            'doctor_id' => $doctorId ?? $this->doctorA->id,
            'created_by_user_id' => $this->medicaA->id,
            'plan' => 'PLAN ORIGINAL',
        ]));
    }

    private function dto(int $orgId, int $patientId, int $userId, ?int $doctorId = null): ConsultationDTO
    {
        return new ConsultationDTO(
            organizationId: $orgId, patientId: $patientId, createdByUserId: $userId, doctorId: $doctorId,
            serviceId: null, consultedAt: now()->toDateTimeString(), visitKind: null, clinicOrHospital: null,
            consultCharge: null, pulse: null, bpSystolic: null, bpDiastolic: null, respiratoryRate: null,
            temperatureC: null, oxygenSaturation: null, glucoseMgDl: null, weightKg: null, heightM: null, bmi: null,
            reason: 'Ficticia', subjective: null, objective: null, assessment: null, plan: null, extraNotes: null,
            reviewOfSystems: null, physicalExam: null, specialtyCode: null, specialtyData: null,
            specialtyVisualData: null, medicalNotes: null,
        );
    }
}
