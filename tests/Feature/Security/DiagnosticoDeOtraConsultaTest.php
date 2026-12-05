<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión de seguridad 2026-11-23: el {diagnosis} de /consultations/{consultation}/diagnoses/{diagnosis} debe ser de
 * esa consulta. Antes, desde una consulta propia se editaba o borraba el diagnóstico de cualquier otra (otro médico u
 * otra organización) con solo cambiar el id. Datos ficticios.
 */
class DiagnosticoDeOtraConsultaTest extends TestCase
{
    use RefreshDatabase;

    private User $medicoA;

    private Consultation $consultaA;

    private ConsultationDiagnosis $dxA;

    private ConsultationDiagnosis $dxAjeno;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        // Como en RolesAndPermissionsSeeder: el Médico edita sus consultas (manageDiagnoses, H5 del 2026-11-28).
        Permission::findOrCreate('editar consulta', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('editar consulta');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        [$this->medicoA, , $this->consultaA, $this->dxA] = $this->escenario('a');
        [, , , $this->dxAjeno] = $this->escenario('b');
    }

    /** @return array{0: User, 1: Patient, 2: Consultation, 3: ConsultationDiagnosis} */
    private function escenario(string $sufijo): array
    {
        $org = Organization::create(['name' => 'Org '.$sufijo, 'slug' => 'org-'.$sufijo.'-'.uniqid(), 'status' => 'active']);
        $medico = User::factory()->create(['email' => "medico-{$sufijo}@example.test", 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $org->id]);
        $medico->assignRole('Médico');
        $medico->organizations()->attach($org->id);

        $paciente = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $medico->id]);
        $paciente->doctors()->attach($medico->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $consulta = Consultation::withoutGlobalScopes()->create(Consultation::factory()->raw([
            'organization_id' => $org->id,
            'patient_id' => $paciente->id,
            'created_by_user_id' => $medico->id,
        ]));
        $dx = ConsultationDiagnosis::create([
            'consultation_id' => $consulta->id, 'code_system' => 'icd10', 'code' => 'J00', 'description' => 'Rinofaringitis', 'is_primary' => true,
        ]);

        return [$medico, $paciente, $consulta, $dx];
    }

    public function test_no_se_edita_el_diagnostico_de_otra_consulta_desde_la_propia(): void
    {
        $this->actingAs($this->medicoA)
            ->putJson(route('consultations.diagnoses.update', [$this->consultaA, $this->dxAjeno]), [
                'code_system' => 'icd10', 'code' => 'Z00', 'description' => 'Cambiado', 'is_primary' => true,
            ])
            ->assertNotFound();

        $this->assertSame('J00', $this->dxAjeno->fresh()->code);
    }

    public function test_no_se_borra_el_diagnostico_de_otra_consulta_desde_la_propia(): void
    {
        $this->actingAs($this->medicoA)
            ->deleteJson(route('consultations.diagnoses.destroy', [$this->consultaA, $this->dxAjeno]))
            ->assertNotFound();

        $this->assertNotNull(ConsultationDiagnosis::find($this->dxAjeno->id));
    }

    public function test_el_medico_sigue_editando_y_borrando_los_diagnosticos_de_su_consulta(): void
    {
        $this->actingAs($this->medicoA)
            ->putJson(route('consultations.diagnoses.update', [$this->consultaA, $this->dxA]), [
                'code_system' => 'icd10', 'code' => 'J02', 'description' => 'Faringitis', 'is_primary' => true,
            ])
            ->assertOk();
        $this->assertSame('J02', $this->dxA->fresh()->code);

        $this->actingAs($this->medicoA)
            ->deleteJson(route('consultations.diagnoses.destroy', [$this->consultaA, $this->dxA]))
            ->assertNoContent();
        $this->assertNull(ConsultationDiagnosis::find($this->dxA->id));
        $this->assertNotNull(ConsultationDiagnosis::withTrashed()->find($this->dxA->id), 'NOM-004: el borrado es lógico');
    }

    public function test_un_paciente_no_borra_diagnosticos_aunque_sea_de_la_organizacion(): void
    {
        $pacienteUser = User::factory()->create(['email' => 'paciente@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->consultaA->organization_id]);
        $pacienteUser->assignRole('Paciente');
        $pacienteUser->organizations()->attach($this->consultaA->organization_id);
        Patient::withoutGlobalScopes()->whereKey($this->consultaA->patient_id)->update(['user_id' => $pacienteUser->id]);

        $this->actingAs($pacienteUser)
            ->deleteJson(route('consultations.diagnoses.destroy', [$this->consultaA, $this->dxA]))
            ->assertForbidden();

        $this->assertNotNull(ConsultationDiagnosis::find($this->dxA->id));
    }
}
