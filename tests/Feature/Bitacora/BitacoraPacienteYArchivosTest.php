<?php

namespace Tests\Feature\Bitacora;

use App\Models\ArchivoMedico;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\PatientVaccine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Bitacora\Concerns\RevisaBitacora;
use Tests\TestCase;

/**
 * Lo que el paciente agrega o quita de su expediente (vacunas, medicamentos, historia de entrada) y los archivos
 * médicos de la API: ahora cada acción deja un renglón encadenado en audit_logs, con el paciente como actor y la vía
 * (portal o app). Datos ficticios.
 */
class BitacoraPacienteYArchivosTest extends TestCase
{
    use RefreshDatabase;
    use RevisaBitacora;

    private Organization $org;

    private User $pacienteUser;

    private Patient $paciente;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Administrador', 'Super Admin'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        $this->org = Organization::create(['name' => 'Org', 'slug' => 'consultorio-'.uniqid(), 'status' => 'active']);
        $this->pacienteUser = User::factory()->create([
            'current_organization_id' => $this->org->id, 'is_active' => true, 'password_changed_at' => now(),
        ]);
        $this->pacienteUser->assignRole('Paciente');
        $this->paciente = Patient::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->pacienteUser->id]);
    }

    public function test_vacuna_que_registra_y_quita_el_paciente_en_el_portal(): void
    {
        $this->actingAs($this->pacienteUser)->post(route('portal.vaccines.store'), [
            'vaccine_name' => 'Vacuna ficticia', 'applied_on' => now()->subMonth()->toDateString(), 'is_covid' => false,
        ])->assertRedirect();
        $this->assertAccionRegistrada('patient_vaccine.created', $this->pacienteUser->id,
            ['paciente_id' => $this->paciente->id, 'via' => 'portal'], 'Vacuna ficticia');

        $v = PatientVaccine::where('patient_id', $this->paciente->id)->firstOrFail();
        $this->actingAs($this->pacienteUser)->delete(route('portal.vaccines.destroy', $v->id))->assertRedirect();
        $this->assertAccionRegistrada('patient_vaccine.deleted', $this->pacienteUser->id, ['paciente_id' => $this->paciente->id, 'via' => 'portal']);
    }

    public function test_vacuna_que_registra_y_quita_el_paciente_en_la_app(): void
    {
        $this->actingAs($this->pacienteUser, 'sanctum')->postJson('/api/patient/vacunas', [
            'vaccine_name' => 'Vacuna ficticia', 'is_covid' => false,
        ])->assertCreated();
        $this->assertAccionRegistrada('patient_vaccine.created', $this->pacienteUser->id,
            ['paciente_id' => $this->paciente->id, 'via' => 'app_paciente'], 'Vacuna ficticia');

        $v = PatientVaccine::where('patient_id', $this->paciente->id)->firstOrFail();
        $this->actingAs($this->pacienteUser, 'sanctum')->deleteJson('/api/patient/vacunas/'.$v->id)->assertOk();
        $this->assertAccionRegistrada('patient_vaccine.deleted', $this->pacienteUser->id, ['paciente_id' => $this->paciente->id, 'via' => 'app_paciente']);
    }

    public function test_medicamento_que_registra_y_quita_el_paciente_en_la_app(): void
    {
        $this->actingAs($this->pacienteUser, 'sanctum')->postJson('/api/patient/medicamentos', [
            'name' => 'Medicamento ficticio',
        ])->assertCreated();
        $this->assertAccionRegistrada('patient_medication.created', $this->pacienteUser->id,
            ['paciente_id' => $this->paciente->id, 'via' => 'app_paciente'], 'Medicamento ficticio');

        $m = PatientMedication::where('patient_id', $this->paciente->id)->firstOrFail();
        $this->actingAs($this->pacienteUser, 'sanctum')->deleteJson('/api/patient/medicamentos/'.$m->id)->assertOk();
        $this->assertAccionRegistrada('patient_medication.deactivated', $this->pacienteUser->id, ['paciente_id' => $this->paciente->id]);
        $this->assertSame($m->id, (int) \DB::table('audit_logs')->where('action', 'patient_medication.deactivated')->value('entity_id'));
    }

    public function test_quitar_un_medicamento_ajeno_no_deja_registro(): void
    {
        $ajeno = PatientMedication::create(['patient_id' => Patient::factory()->create(['organization_id' => $this->org->id])->id, 'name' => 'Otro', 'active' => true]);

        $this->actingAs($this->pacienteUser, 'sanctum')->deleteJson('/api/patient/medicamentos/'.$ajeno->id)->assertOk();

        $this->assertSame(0, \DB::table('audit_logs')->where('action', 'patient_medication.deactivated')->count());
    }

    public function test_paso_de_la_historia_de_entrada_del_paciente(): void
    {
        $this->actingAs($this->pacienteUser)->post('/v2/portal/historia-clinica/alergias', ['no_known_allergies' => true])->assertRedirect();

        $this->assertAccionRegistrada('patient.intake_step', $this->pacienteUser->id, ['paso' => 'alergias', 'via' => 'portal']);
    }

    public function test_archivos_medicos_de_la_api_lista_alta_y_baja(): void
    {
        Storage::fake('gcs');
        $medico = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true]);
        $medico->assignRole('Médico');
        $this->paciente->doctors()->attach($medico->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $this->actingAs($medico, 'sanctum')->getJson(route('api.pacientes.archivos.index', $this->paciente))->assertOk();
        $this->assertLecturaRegistrada('view_files', $this->paciente->id, $medico->id);

        $this->actingAs($medico, 'sanctum')->post(route('api.archivos.subir'), [
            'paciente_id' => $this->paciente->id, 'tipo' => 'otro',
            'archivo' => UploadedFile::fake()->create('estudio.pdf', 10, 'application/pdf'),
        ])->assertCreated();
        $this->assertAccionRegistrada('archivo_medico.created', $medico->id, ['paciente_id' => $this->paciente->id, 'tipo' => 'otro'], 'estudio');

        $a = ArchivoMedico::where('paciente_id', $this->paciente->id)->firstOrFail();
        $this->actingAs($medico, 'sanctum')->deleteJson(route('api.archivos.destroy', $a))->assertNoContent();
        $this->assertAccionRegistrada('archivo_medico.deleted', $medico->id, ['paciente_id' => $this->paciente->id]);
    }
}
