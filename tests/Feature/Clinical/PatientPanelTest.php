<?php

namespace Tests\Feature\Clinical;

use App\Ai\Tools\PatientContextTool;
use App\Models\BiosignalStudy;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAnthropometric;
use App\Models\PatientMeasurement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Tools\Request as ToolRequest;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Panel del paciente (vista del médico): /v2/patients/{id}/panel.
 *
 * Regresión 2026-11-09: el panel salía «Sin datos de signos vitales» aunque el expediente tenía
 * peso e IMC, porque solo leía las columnas vitales de `consultations` (y la página ni pintaba
 * peso/IMC). La antropometría vive en `patient_anthropometrics`. Datos 100 % ficticios.
 */
class PatientPanelTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);

        foreach (['Super Admin', 'Administrador', 'Médico', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }

        $this->org = Organization::create(['name' => 'Clínica Ficticia', 'slug' => 'clinica-ficticia', 'status' => 'active']);
    }

    private function medico(): User
    {
        $user = User::factory()->create([
            'current_organization_id' => $this->org->id,
            'email_verified_at' => now(),
            'password_changed_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $user->assignRole('Médico');
        $this->org->users()->attach($user->id, ['role' => 'doctor']);

        return $user;
    }

    private function ligar(Patient $patient, User $user, bool $viewAll = true, string $role = 'owner'): void
    {
        $patient->doctors()->syncWithoutDetaching([$user->id => [
            'role' => $role,
            'permissions' => json_encode(['view_all_consultations' => $viewAll]),
            'granted_by_user_id' => $user->id,
            'access_granted_at' => now(),
        ]]);
    }

    private function paciente(User $owner): Patient
    {
        $patient = Patient::factory()->create([
            'organization_id' => $this->org->id,
            'created_by_user_id' => $owner->id,
            'first_name' => 'Ficticio',
            'paternal_last_name' => 'Prueba',
            'sex' => 'M',
            'birth_date' => '1980-05-10',
        ]);
        $this->ligar($patient, $owner);

        return $patient;
    }

    /** Consulta SIN signos vitales en sus columnas (como las cargas por script). */
    private function consultaSinVitales(Patient $patient, User $author, string $when): Consultation
    {
        return Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $author->id,
            'consulted_at' => $when,
            'pulse' => null, 'bp_systolic' => null, 'bp_diastolic' => null, 'respiratory_rate' => null,
            'temperature_c' => null, 'oxygen_saturation' => null, 'glucose_mg_dl' => null,
            'weight_kg' => null, 'height_m' => null, 'bmi' => null,
        ]);
    }

    public function test_peso_e_imc_salen_de_la_antropometria_aunque_la_consulta_no_traiga_vitales(): void
    {
        $doc = $this->medico();
        $patient = $this->paciente($doc);
        $this->consultaSinVitales($patient, $doc, '2026-01-10 10:00:00');

        PatientAnthropometric::create(['patient_id' => $patient->id, 'recorded_at' => '2026-01-10 09:00:00', 'weight_kg' => 100, 'height_cm' => 180]);
        PatientAnthropometric::create(['patient_id' => $patient->id, 'recorded_at' => '2026-03-10 09:00:00', 'weight_kg' => 95]);
        PatientAnthropometric::create(['patient_id' => $patient->id, 'recorded_at' => '2026-06-10 09:00:00', 'weight_kg' => 90, 'bmi' => 27.8]);

        $this->actingAs($doc)
            ->get("/v2/patients/{$patient->id}/panel")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Patients/Panel')
                ->has('panel.vitals.weight', 3)
                ->where('panel.vitals.weight.0.value', 100)
                ->where('panel.vitals.weight.0.source', 'antropometria')
                ->where('panel.vitals.weight.2.value', 90)
                ->has('panel.vitals.bmi', 3)
                // 100 / 1.8² = 30.9 (del registro con talla); 95 / 1.8² = 29.3 calculado con la talla previa
                ->where('panel.vitals.bmi.0.value', 30.86)
                ->where('panel.vitals.bmi.1.value', 29.3)
                ->where('panel.vitals.bmi.1.derived', true)
                ->where('panel.vitals.bmi.2.value', 27.8)
                ->where('panel.summary.consultations_count', 1)
            );
    }

    public function test_el_mismo_dia_manda_la_consulta_y_se_juntan_las_dos_fuentes(): void
    {
        $doc = $this->medico();
        $patient = $this->paciente($doc);

        Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $patient->id, 'created_by_user_id' => $doc->id,
            'consulted_at' => '2026-02-01 18:30:00',
            'weight_kg' => 88.5, 'height_m' => 1.75, 'bmi' => 28.9, 'bp_systolic' => 128, 'bp_diastolic' => 82, 'pulse' => 74,
        ]);
        PatientAnthropometric::create(['patient_id' => $patient->id, 'recorded_at' => '2026-02-01 09:00:00', 'weight_kg' => 88.0]);
        PatientAnthropometric::create(['patient_id' => $patient->id, 'recorded_at' => '2026-04-01 09:00:00', 'weight_kg' => 86.0, 'waist_cm' => 96]);

        $this->actingAs($doc)
            ->get("/v2/patients/{$patient->id}/panel")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('panel.vitals.weight', 2)
                ->where('panel.vitals.weight.0.value', 88.5)
                ->where('panel.vitals.weight.0.source', 'consulta')
                ->where('panel.vitals.weight.1.source', 'antropometria')
                ->has('panel.vitals.bp', 1)
                ->where('panel.vitals.bp.0.value', 128)
                ->where('panel.vitals.bp.0.value2', 82)
                ->has('panel.vitals.waist', 1)
                ->has('panel.vitals.pulse', 1)
            );
    }

    public function test_laboratorios_numericos_hacen_tendencia_y_los_de_texto_salen_en_recientes(): void
    {
        $doc = $this->medico();
        $patient = $this->paciente($doc);
        $base = ['organization_id' => $this->org->id, 'patient_id' => $patient->id, 'file_id' => null, 'result_text' => null];

        ClinicalResult::factory()->create($base + ['title' => 'HbA1c', 'numeric_value' => 6.4, 'unit' => '%', 'reference_range' => '4.0-5.6', 'observed_at' => '2026-01-15 08:00:00']);
        ClinicalResult::factory()->create($base + ['title' => 'Hba1c ', 'numeric_value' => 5.6, 'unit' => '%', 'reference_range' => '4.0-5.6', 'observed_at' => '2026-09-15 08:00:00']);
        ClinicalResult::factory()->create($base + ['title' => 'Ácido úrico', 'numeric_value' => 8.1, 'unit' => 'mg/dL', 'reference_range' => '3.5-7.2', 'observed_at' => '2026-09-15 08:00:00']);
        ClinicalResult::factory()->create(['title' => 'Biometría hemática', 'numeric_value' => null, 'unit' => null, 'reference_range' => null, 'result_text' => 'Serie roja y blanca sin alteraciones.', 'observed_at' => '2026-09-16 08:00:00'] + $base);

        $this->actingAs($doc)
            ->get("/v2/patients/{$patient->id}/panel")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('panel.labs.trends', 2)
                // HbA1c primero (analito clave), agrupado aunque el título cambie de mayúsculas/espacios
                ->where('panel.labs.trends.0.title', 'Hba1c')
                ->has('panel.labs.trends.0.points', 2)
                ->where('panel.labs.trends.0.last.value', 5.6)
                ->where('panel.labs.trends.0.previous.value', 6.4)
                ->where('panel.labs.trends.0.delta', -0.8)
                ->where('panel.labs.trends.0.flag', null)
                ->where('panel.labs.trends.1.flag', 'alto')
                ->has('panel.labs.recent', 1)
                ->where('panel.labs.recent.0.title', 'Biometría hemática')
                ->where('panel.labs.recent.0.value', null)
                ->where('panel.labs.total', 4)
            );
    }

    public function test_tratamiento_es_la_receta_mas_reciente_y_los_estudios_se_listan(): void
    {
        $doc = $this->medico();
        $patient = $this->paciente($doc);

        $vieja = $this->consultaSinVitales($patient, $doc, '2026-01-10 10:00:00');
        $nueva = $this->consultaSinVitales($patient, $doc, '2026-05-10 10:00:00');
        $this->consultaSinVitales($patient, $doc, '2026-07-10 10:00:00'); // sin receta

        ConsultationPrescription::create(['consultation_id' => $vieja->id, 'medication' => 'Medicamento A', 'dosage' => '1 tab', 'frequency' => 'c/24 h', 'duration' => '30 días']);
        ConsultationPrescription::create(['consultation_id' => $nueva->id, 'medication' => 'Medicamento B', 'dosage' => '2 tab', 'frequency' => 'c/12 h', 'duration' => '90 días']);

        BiosignalStudy::create([
            'patient_id' => $patient->id, 'organization_id' => $this->org->id, 'file_type' => 'ecg', 'specialty' => 'cardiologia',
            'original_filename' => 'ecg-ficticio.xml', 'disk' => 'local', 'storage_path' => 'x/ecg.xml', 'status' => 'ready', 'size_bytes' => 10, 'uploaded_by' => $doc->id,
        ]);

        $this->actingAs($doc)
            ->get("/v2/patients/{$patient->id}/panel")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('panel.treatment.current.consultation_id', $nueva->id)
                ->has('panel.treatment.current.items', 1)
                ->where('panel.treatment.current.items.0.medication', 'Medicamento B')
                ->where('panel.treatment.prescriptions_total', 2)
                ->has('panel.studies', 1)
                ->where('panel.studies.0.kind', 'biosignal')
                ->where('panel.studies.0.kind_label', 'ECG')
            );
    }

    public function test_medico_sin_ver_todas_solo_ve_los_vitales_de_sus_consultas(): void
    {
        $owner = $this->medico();
        $guest = $this->medico();
        $patient = $this->paciente($owner);
        $this->ligar($patient, $guest, viewAll: false, role: 'guest');

        Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $patient->id, 'created_by_user_id' => $owner->id,
            'consulted_at' => '2026-02-01 10:00:00', 'weight_kg' => 80,
        ]);
        Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $patient->id, 'created_by_user_id' => $guest->id,
            'consulted_at' => '2026-03-01 10:00:00', 'weight_kg' => 79,
        ]);

        $this->actingAs($guest)
            ->get("/v2/patients/{$patient->id}/panel")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('panel.summary.consultations_count', 1)
                ->where('panel.summary.restricted_to_own_consultations', true)
                ->has('panel.vitals.weight', 1)
                ->where('panel.vitals.weight.0.value', 79)
            );
    }

    public function test_medico_sin_relacion_con_el_paciente_no_entra_al_panel(): void
    {
        $owner = $this->medico();
        $extraño = $this->medico();
        $patient = $this->paciente($owner);

        $this->actingAs($extraño)
            ->get("/v2/patients/{$patient->id}/panel")
            ->assertNotFound();
    }

    public function test_lo_reportado_por_el_paciente_va_aparte_y_la_lectura_queda_en_bitacora(): void
    {
        $doc = $this->medico();
        $patient = $this->paciente($doc);

        PatientMeasurement::create([
            'patient_id' => $patient->id, 'type' => 'weight', 'value' => 77.2, 'unit' => 'kg',
            'measured_at' => '2026-10-01 15:00:00', 'source' => 'patient',
        ]);
        PatientMeasurement::create([
            'patient_id' => $patient->id, 'type' => 'bp', 'value' => 121, 'value2' => 79, 'unit' => 'mmHg',
            'measured_at' => '2026-10-02 15:00:00', 'source' => 'patient',
        ]);

        $this->actingAs($doc)
            ->get("/v2/patients/{$patient->id}/panel")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('panel.vitals.weight', 0)
                ->has('panel.reported.weight', 1)
                ->where('panel.reported.weight.0.source', 'paciente')
                ->where('panel.reported.bp.0.value2', 79)
            );

        $this->assertTrue(DB::table('patient_record_views')
            ->where('patient_id', $patient->id)
            ->where('user_id', $doc->id)
            ->where('action', 'view_panel')
            ->exists());
    }

    /** Regla 12: el Residente lee las mismas tendencias que muestra el panel. */
    public function test_el_residente_conoce_las_tendencias_del_panel(): void
    {
        $doc = $this->medico();
        $patient = $this->paciente($doc);
        $this->consultaSinVitales($patient, $doc, '2026-01-10 10:00:00');
        PatientAnthropometric::create(['patient_id' => $patient->id, 'recorded_at' => '2026-01-10 09:00:00', 'weight_kg' => 100, 'height_cm' => 180]);
        PatientAnthropometric::create(['patient_id' => $patient->id, 'recorded_at' => '2026-06-10 09:00:00', 'weight_kg' => 90]);
        ClinicalResult::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $patient->id, 'title' => 'LDL', 'numeric_value' => 150, 'unit' => 'mg/dL', 'reference_range' => '0-130', 'observed_at' => '2026-06-01 08:00:00', 'file_id' => null]);

        $this->actingAs($doc);
        $out = json_decode((new PatientContextTool($patient, $doc))->handle(new ToolRequest(['section' => 'tendencias'])), true);

        $t = $out['tendencias'];
        $this->assertSame(2, $t['peso']['registros']);
        $this->assertStringContainsString('90', $t['peso']['ultimo']);
        $this->assertSame('-10 kg', $t['peso']['cambio']);
        $this->assertSame('alto', $t['laboratorios'][0]['fuera_de_rango']);

        // En el portal (MIP del paciente) la sección no existe: cae al perfil.
        $paciente = json_decode((new PatientContextTool($patient, $doc, forPatient: true))->handle(new ToolRequest(['section' => 'tendencias'])), true);
        $this->assertArrayNotHasKey('tendencias', $paciente);
    }
}
