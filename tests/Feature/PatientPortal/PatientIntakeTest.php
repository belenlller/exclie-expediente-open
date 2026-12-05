<?php

namespace Tests\Feature\PatientPortal;

use App\Ai\Tools\PatientContextTool;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientAntecedent;
use App\Models\PatientMedication;
use App\Models\Scopes\DoctorPatientScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Tools\Request as ToolRequest;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cuestionario de entrada del paciente ("Mi historia clínica").
 */
class PatientIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Administrador', 'Super Admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        Organization::create(['name' => 'Clínica grande', 'slug' => 'clinica-grande', 'status' => 'active']);
    }

    private function registerPatient(string $email = 'pac@example.com'): User
    {
        $this->post('/register', [
            'perfil' => 'paciente',
            'name' => 'Rosa Prueba',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
            'acepta_aviso' => '1',
        ]);

        return User::where('email', $email)->firstOrFail();
    }

    private function savePersonal(User $user, string $sex = 'F'): Patient
    {
        $this->actingAs($user)->post('/v2/portal/historia-clinica/personales', [
            'first_name' => 'Rosa',
            'paternal_last_name' => 'Prueba',
            'birth_date' => '1985-03-02',
            'sex' => $sex,
            'mobile_phone' => '614 111 2233',
            'curp' => 'xaxx850302mchxxx06',
            'blood_type' => 'O+',
            'emergency_contact_name' => 'Contacto',
            'emergency_phone' => '6140000000',
        ])->assertSessionHasNoErrors();

        return Patient::withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
    }

    public function test_first_step_creates_the_patient_record_in_the_personal_org(): void
    {
        $user = $this->registerPatient();

        $this->actingAs($user)->get('/v2/portal/historia-clinica')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/PatientPortal/Intake', false)
                ->where('has_record', false)
                ->where('resume_step', 'personales')
                ->where('answers.personales.first_name', 'Rosa')
                // "No tengo alergias conocidas" seleccionado por defecto.
                ->where('answers.alergias.no_known_allergies', true));

        // Otros pasos exigen primero los datos personales.
        $this->actingAs($user)->post('/v2/portal/historia-clinica/alergias', ['no_known_allergies' => true])
            ->assertSessionHasErrors('step');

        $patient = $this->savePersonal($user);

        $this->assertSame((int) $user->current_organization_id, (int) $patient->organization_id);
        $this->assertNotSame(1, (int) $patient->organization_id);
        $this->assertSame($user->id, (int) $patient->created_by_user_id);
        $this->assertSame('XAXX850302MCHXXX06', $patient->curp);
        $this->assertSame(['personales'], $patient->intake_progress['completed_steps']);

        // Ya con expediente, el tablero lo lleva a su portal.
        $this->actingAs($user)->get('/v2/dashboard')->assertRedirect(route('portal.index'));
    }

    public function test_allergies_default_no_known_is_saved_with_patient_provenance(): void
    {
        $user = $this->registerPatient();
        $patient = $this->savePersonal($user);

        // Default de la pantalla: "No tengo alergias conocidas".
        $this->actingAs($user)->post('/v2/portal/historia-clinica/alergias', [
            'no_known_allergies' => true,
            'items' => [],
        ])->assertSessionHasNoErrors();

        $patient->refresh();
        $this->assertTrue($patient->no_known_allergies);
        $this->assertSame(0, PatientAllergy::withoutGlobalScopes()->where('patient_id', $patient->id)->count());

        // Contradicción: marca "no tengo" y escribe alergias.
        $this->actingAs($user)->post('/v2/portal/historia-clinica/alergias', [
            'no_known_allergies' => true,
            'items' => [['allergen' => 'Penicilina', 'allergy_type' => 'MEDICAMENTO', 'severity' => 'GRAVE']],
        ])->assertSessionHasErrors('items');

        // Ahora sí tiene alergias.
        $this->actingAs($user)->post('/v2/portal/historia-clinica/alergias', [
            'no_known_allergies' => false,
            'items' => [['allergen' => 'Penicilina', 'allergy_type' => 'MEDICAMENTO', 'severity' => 'GRAVE', 'reaction_description' => 'Ronchas']],
        ])->assertSessionHasNoErrors();

        $patient->refresh();
        $this->assertFalse($patient->no_known_allergies);
        $allergy = PatientAllergy::withoutGlobalScopes()->where('patient_id', $patient->id)->firstOrFail();
        $this->assertSame('Penicilina', $allergy->allergen);
        $this->assertSame(PatientAllergy::SOURCE_PATIENT_INTAKE, $allergy->source);
        $this->assertSame($user->id, (int) $allergy->created_by_user_id);
    }

    public function test_patient_intake_never_touches_doctor_captured_data(): void
    {
        $user = $this->registerPatient();
        $patient = $this->savePersonal($user);

        // Dato capturado por personal clínico (source NULL).
        PatientAllergy::withoutGlobalScopes()->create([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'allergy_type' => 'ALIMENTO',
            'allergen' => 'Mariscos',
            'severity' => 'MODERADA',
            'is_active' => true,
        ]);

        $this->actingAs($user)->post('/v2/portal/historia-clinica/alergias', [
            'no_known_allergies' => false,
            'items' => [['allergen' => 'Polen', 'allergy_type' => 'AMBIENTAL', 'severity' => 'LEVE']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post('/v2/portal/historia-clinica/alergias', [
            'no_known_allergies' => false,
            'items' => [['allergen' => 'Látex', 'allergy_type' => 'LATEX', 'severity' => 'LEVE']],
        ])->assertSessionHasNoErrors();

        // withoutGlobalScope (singular): quitar solo el scope médico↔paciente, conservar SoftDeletes.
        $active = PatientAllergy::withoutGlobalScope(DoctorPatientScope::class)->where('patient_id', $patient->id)->pluck('allergen')->sort()->values()->all();
        $this->assertSame(['Látex', 'Mariscos'], $active);
        // La versión anterior del paciente quedó soft-deleted, no borrada.
        $this->assertSame(1, PatientAllergy::withoutGlobalScope(DoctorPatientScope::class)->onlyTrashed()->where('patient_id', $patient->id)->count());
    }

    public function test_full_intake_saves_antecedents_medications_habits_and_completes(): void
    {
        $user = $this->registerPatient();
        $patient = $this->savePersonal($user, 'F');

        $post = fn (string $step, array $data) => $this->actingAs($user)
            ->post("/v2/portal/historia-clinica/{$step}", $data)
            ->assertSessionHasNoErrors();

        $post('alergias', ['no_known_allergies' => true]);
        $post('patologicos', ['denied' => false, 'items' => [['description' => 'Diabetes', 'since_text' => '2015'], ['description' => 'Asma']]]);
        $post('quirurgicos', ['denied' => true, 'items' => []]);
        $post('heredofamiliares', ['denied' => false, 'items' => [['condition' => 'Hipertensión arterial', 'relative' => 'Madre']]]);
        $post('medicamentos', ['none' => false, 'items' => [['name' => 'Metformina', 'strength' => '850 mg', 'frequency' => 'Cada 12 horas']]]);
        $post('habitos', ['tabaco' => 'actual', 'cigarros_dia' => 5, 'alcohol' => 'ocasional']);

        $patient->refresh();
        $this->assertNull($patient->intake_completed_at, 'Falta el paso gineco-obstétrico (sexo F).');

        $post('gineco', ['menarca' => 12, 'gestas' => 2, 'partos' => 1, 'cesareas' => 1, 'abortos' => 0]);

        $patient->refresh();
        $this->assertNotNull($patient->intake_completed_at);

        $rows = PatientAntecedent::withoutGlobalScopes()->where('patient_id', $patient->id)->get();
        $this->assertTrue($rows->every(fn ($a) => $a->source === PatientAntecedent::SOURCE_PATIENT_INTAKE));
        $this->assertEqualsCanonicalizing(['Diabetes', 'Asma'], $rows->where('antecedent_type', 'PATOLOGICO')->pluck('description')->all());
        $this->assertTrue((bool) $rows->firstWhere('antecedent_type', 'QUIRURGICO')->is_denied);
        $this->assertSame('Hipertensión arterial — Madre', $rows->firstWhere('antecedent_type', 'HEREDOFAMILIAR')->description);
        $this->assertStringContainsString('5 cigarros', $rows->where('antecedent_type', 'NO_PATOLOGICO')->pluck('description')->implode('|'));
        $this->assertSame(2, (int) $rows->firstWhere('antecedent_type', 'GINECOLOGICO')->gestas);

        $this->assertSame(['Metformina'], PatientMedication::where('patient_id', $patient->id)->where('active', true)->pluck('name')->all());

        // Reanudable / prellenado al volver.
        $this->actingAs($user)->get('/v2/portal/historia-clinica')
            ->assertInertia(fn (Assert $page) => $page
                ->where('has_record', true)
                ->where('answers.patologicos.items.0.description', 'Diabetes')
                ->where('answers.heredofamiliares.items.0.relative', 'Madre')
                ->where('answers.habitos.tabaco', 'actual')
                ->where('answers.medicamentos.items.0.name', 'Metformina'));

        // Regla 12: el Residente ve la procedencia.
        $tool = new PatientContextTool($patient->fresh(), User::factory()->create());
        $profile = json_decode($tool->handle(new ToolRequest(['section' => 'perfil'])), true);
        $this->assertSame('niega alergias', $profile['alergias']['estado']);
        $this->assertSame('paciente', $profile['alergias']['procedencia']['fuente']);
        $this->assertSame('reportado por el paciente', $profile['antecedentes'][0]['procedencia']);
        $this->assertContains('Metformina 850 mg Cada 12 horas', $profile['medicamentos_reportados_por_paciente']);
    }

    public function test_existing_portal_patient_can_use_intake_prefilled(): void
    {
        $clinic = Organization::create(['name' => 'Consultorio', 'slug' => 'consultorio-p', 'status' => 'active']);
        $patientUser = User::factory()->create(['is_active' => true, 'is_onboarding_complete' => true, 'password_changed_at' => now()]);
        $patientUser->assignRole('Paciente');

        $patient = Patient::withoutGlobalScopes()->create([
            'organization_id' => $clinic->id,
            'first_name' => 'Pedro',
            'paternal_last_name' => 'Invitado',
            'sex' => 'M',
            'birth_date' => '1970-01-01',
            'user_id' => $patientUser->id,
        ]);
        PatientAntecedent::withoutGlobalScopes()->create([
            'organization_id' => $clinic->id,
            'patient_id' => $patient->id,
            'antecedent_type' => 'PATOLOGICO',
            'description' => 'Hipotiroidismo',
        ]);

        $this->actingAs($patientUser)->get('/v2/portal/historia-clinica')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('has_record', true)
                ->where('answers.personales.first_name', 'Pedro')
                ->where('answers.patologicos.clinical.0', 'Hipotiroidismo')
                // Sin paso gineco para sexo M.
                ->where('steps', fn ($steps) => ! collect($steps)->contains('gineco')));

        $this->actingAs($patientUser)->post('/v2/portal/historia-clinica/patologicos', [
            'denied' => false,
            'items' => [['description' => 'Migraña']],
        ])->assertSessionHasNoErrors();

        $descriptions = PatientAntecedent::withoutGlobalScopes()->where('patient_id', $patient->id)->pluck('description')->sort()->values()->all();
        $this->assertSame(['Hipotiroidismo', 'Migraña'], $descriptions);
        // Se guarda en el expediente del médico (organización del consultorio).
        $this->assertSame($clinic->id, (int) PatientAntecedent::withoutGlobalScopes()->where('description', 'Migraña')->value('organization_id'));
    }

    public function test_doctors_cannot_use_the_patient_intake(): void
    {
        $org = Organization::create(['name' => 'Consultorio', 'slug' => 'consultorio-d', 'status' => 'active']);
        $doctor = User::factory()->create(['current_organization_id' => $org->id, 'is_active' => true, 'is_onboarding_complete' => true]);
        $doctor->assignRole('Médico');

        $this->actingAs($doctor)->get('/v2/portal/historia-clinica')->assertForbidden();
    }
}
