<?php

namespace Tests\Feature\Clinical;

use App\Models\Dermatome;
use App\Models\DermatomeAssessment;
use App\Models\DermatomeAssessmentMark;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cierra el IDOR del módulo de dermatomas.
 *
 * Antes de la policy los 11 endpoints solo tenían middleware `auth`: seis de
 * ellos (sign, destroy, update, updateMark, destroyMark, aiSummary) reciben el
 * recurso por id sin pasar por el route-binding de `{patient}` que aplica
 * DoctorPatientScope, así que cualquier usuario clínico podía operar sobre la
 * evaluación de otro consultorio con solo cambiar el número en la URL.
 */
class DermatomeAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
        $this->seed(\Database\Seeders\DermatomesSeeder::class);
    }

    /** Médico operativo: activo, onboarding hecho, con la especialidad encendida. */
    private function medico(Organization $org, bool $conEspecialidad = true): User
    {
        $user = User::factory()->create([
            'current_organization_id' => $org->id,
            'password_changed_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
            'active_specialties' => $conEspecialidad ? ['dermatomes'] : [],
        ]);
        $org->users()->attach($user->id, ['role' => 'doctor']);
        // El resumen IA exige rol clínico desde la revisión de acceso a la IA (2026-11-28, ClinicalAiAccess); en
        // producción todo médico tiene el rol Médico.
        \Spatie\Permission\Models\Role::findOrCreate('Médico', 'web');
        $user->assignRole('Médico');

        return $user;
    }

    /** Sin el pivote `doctor_patient` el binding de {patient} devuelve 404. */
    private function ligar(Patient $patient, User $user): void
    {
        $patient->doctors()->syncWithoutDetaching([$user->id => [
            'role' => 'owner',
            'permissions' => json_encode(['view_all_consultations' => true]),
            'granted_by_user_id' => $user->id,
            'access_granted_at' => now(),
        ]]);
    }

    private function evaluacion(Organization $org, Patient $patient, User $doctor, bool $firmada = false): DermatomeAssessment
    {
        $a = DermatomeAssessment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'organization_id' => $org->id,
            'figure' => 'male',
            'event_label' => 'Exploración',
            'source_type' => 'native',
            'immutable' => false,
        ]);

        if ($firmada) {
            $a->update(['immutable' => true, 'signed_at' => now(), 'signed_by' => $doctor->id]);
        }

        return $a->refresh();
    }

    /**
     * Monta dos consultorios: A con una evaluación, y un médico ajeno en B.
     *
     * @return array{0:DermatomeAssessment, 1:User, 2:Patient}
     */
    private function escenarioDosConsultorios(): array
    {
        $orgA = Organization::factory()->create();
        $medicoA = $this->medico($orgA);
        $pacienteA = Patient::factory()->create(['organization_id' => $orgA->id]);
        $this->ligar($pacienteA, $medicoA);
        $evaluacionA = $this->evaluacion($orgA, $pacienteA, $medicoA);

        $orgB = Organization::factory()->create();
        $intruso = $this->medico($orgB);

        return [$evaluacionA, $intruso, $pacienteA];
    }

    public function test_medico_ajeno_no_puede_listar_evaluaciones_de_otro_consultorio(): void
    {
        [, $intruso, $pacienteA] = $this->escenarioDosConsultorios();

        $this->actingAs($intruso)
            ->getJson(route('v2.patients.dermatome-assessments.index', ['patient' => $pacienteA->id]))
            ->assertStatus(404); // DoctorPatientScope esconde al paciente antes de la policy
    }

    public function test_medico_ajeno_no_puede_firmar_evaluacion_de_otro_consultorio(): void
    {
        [$evaluacionA, $intruso] = $this->escenarioDosConsultorios();

        $this->actingAs($intruso)
            ->postJson(route('v2.dermatome-assessments.sign', ['assessment' => $evaluacionA->id]))
            ->assertForbidden();

        $this->assertFalse($evaluacionA->fresh()->immutable);
    }

    public function test_medico_ajeno_no_puede_borrar_evaluacion_de_otro_consultorio(): void
    {
        [$evaluacionA, $intruso] = $this->escenarioDosConsultorios();

        $this->actingAs($intruso)
            ->deleteJson(route('v2.dermatome-assessments.destroy', ['assessment' => $evaluacionA->id]))
            ->assertForbidden();

        $this->assertNotSoftDeleted('dermatome_assessments', ['id' => $evaluacionA->id]);
    }

    public function test_medico_ajeno_no_puede_editar_evaluacion_de_otro_consultorio(): void
    {
        [$evaluacionA, $intruso] = $this->escenarioDosConsultorios();

        $this->actingAs($intruso)
            ->patchJson(route('v2.dermatome-assessments.update', ['assessment' => $evaluacionA->id]),
                ['event_label' => 'Alterada por un tercero'])
            ->assertForbidden();

        $this->assertSame('Exploración', $evaluacionA->fresh()->event_label);
    }

    public function test_medico_ajeno_no_puede_pedir_resumen_ia_de_otro_consultorio(): void
    {
        [$evaluacionA, $intruso] = $this->escenarioDosConsultorios();

        $this->actingAs($intruso)
            ->postJson(route('v2.dermatome-assessments.ai-summary', ['assessment' => $evaluacionA->id]))
            ->assertForbidden();
    }

    public function test_medico_ajeno_no_puede_tocar_marcas_de_otro_consultorio(): void
    {
        [$evaluacionA, $intruso] = $this->escenarioDosConsultorios();

        $marca = DermatomeAssessmentMark::create([
            'dermatome_assessment_id' => $evaluacionA->id,
            'dermatome_id' => Dermatome::where('code', 'C5')->value('id'),
            'side' => 'left_anterior',
            'color' => '#f44336',
            'pain_level' => 6,
            'pain_type' => 'urente',
        ]);

        $this->actingAs($intruso)
            ->patchJson(route('v2.dermatome-assessment-marks.update', ['mark' => $marca->id]),
                ['pain_level' => 1])
            ->assertForbidden();

        $this->actingAs($intruso)
            ->deleteJson(route('v2.dermatome-assessment-marks.destroy', ['mark' => $marca->id]))
            ->assertForbidden();

        $this->assertSame(6, $marca->fresh()->pain_level);
    }

    public function test_el_medico_dueno_si_puede_operar_su_evaluacion(): void
    {
        $org = Organization::factory()->create();
        $medico = $this->medico($org);
        $paciente = Patient::factory()->create(['organization_id' => $org->id]);
        $this->ligar($paciente, $medico);
        $evaluacion = $this->evaluacion($org, $paciente, $medico);

        $this->actingAs($medico)
            ->getJson(route('v2.patients.dermatome-assessments.index', ['patient' => $paciente->id]))
            ->assertOk();

        $this->actingAs($medico)
            ->patchJson(route('v2.dermatome-assessments.update', ['assessment' => $evaluacion->id]),
                ['notes' => 'Nota general de la evaluación'])
            ->assertOk();

        $this->assertSame('Nota general de la evaluación', $evaluacion->fresh()->notes);
    }

    public function test_sin_la_especialidad_no_se_crea_pero_si_se_ve_lo_existente(): void
    {
        $org = Organization::factory()->create();
        $medico = $this->medico($org, conEspecialidad: false);
        $paciente = Patient::factory()->create(['organization_id' => $org->id]);
        $this->ligar($paciente, $medico);

        // Sin especialidad y sin expediente previo: no puede crear.
        $this->actingAs($medico)
            ->postJson(route('v2.patients.dermatome-assessments.store', ['patient' => $paciente->id]),
                ['event_label' => 'Intento sin especialidad'])
            ->assertForbidden();

        // Pero si el paciente YA tiene evaluaciones, desactivar la especialidad
        // no debe esconderle el expediente.
        $this->evaluacion($org, $paciente, $medico);

        $this->actingAs($medico)
            ->getJson(route('v2.patients.dermatome-assessments.index', ['patient' => $paciente->id]))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_una_evaluacion_firmada_no_se_edita_ni_se_borra_pero_admite_resumen_ia(): void
    {
        $org = Organization::factory()->create();
        $medico = $this->medico($org);
        $paciente = Patient::factory()->create(['organization_id' => $org->id]);
        $this->ligar($paciente, $medico);
        $firmada = $this->evaluacion($org, $paciente, $medico, firmada: true);

        $this->actingAs($medico)
            ->patchJson(route('v2.dermatome-assessments.update', ['assessment' => $firmada->id]),
                ['event_label' => 'Alterada'])
            ->assertForbidden();

        $this->actingAs($medico)
            ->deleteJson(route('v2.dermatome-assessments.destroy', ['assessment' => $firmada->id]))
            ->assertForbidden();

        // El resumen IA sí se permite sobre firmadas (contenido derivado).
        // Sin marcas responde 422, no 403: la autorización pasó.
        $this->actingAs($medico)
            ->postJson(route('v2.dermatome-assessments.ai-summary', ['assessment' => $firmada->id]))
            ->assertStatus(422);
    }

    public function test_super_admin_atraviesa_organizaciones(): void
    {
        [$evaluacionA] = $this->escenarioDosConsultorios();

        // El rol llega por seeder de roles, que no corre con RefreshDatabase.
        \Spatie\Permission\Models\Role::findOrCreate('Super Admin', 'web');

        $sa = User::factory()->create([
            'password_changed_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $sa->assignRole('Super Admin');

        $this->actingAs($sa)
            ->patchJson(route('v2.dermatome-assessments.update', ['assessment' => $evaluacionA->id]),
                ['notes' => 'Revisión de soporte'])
            ->assertOk();
    }
}
