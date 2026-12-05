<?php

namespace Tests\Feature\Clinical;

use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationPrescription;
use App\Models\ConsultationSurgicalNote;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAnthropometric;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mapa clínico: la respuesta de /v2/patients/{id}/graph-data conserva sus claves y suma `mapa`.
 * Datos 100 % ficticios.
 */
class ClinicalMapGraphDataTest extends TestCase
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

    private function consulta(Patient $patient, User $author, string $when, string $dx, string $rx, float $peso): Consultation
    {
        $c = Consultation::factory()->create([
            'organization_id' => $this->org->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $author->id,
            'consulted_at' => $when,
            'visit_kind' => 'SUBSECUENTE',
            'weight_kg' => $peso,
            'bp_systolic' => null,
            'bp_diastolic' => null,
        ]);
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'custom', 'code' => 'PERSONAL', 'description' => $dx, 'is_primary' => true]);
        ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => $rx, 'dosage' => '1 tab', 'frequency' => 'c/24 h', 'duration' => '30 días']);

        return $c;
    }

    public function test_las_claves_de_antes_siguen_y_llega_el_mapa(): void
    {
        $doc = $this->medico();
        $patient = $this->paciente($doc);
        $c1 = $this->consulta($patient, $doc, '2026-01-10 10:00:00', 'Diagnóstico ficticio uno', 'Medicamento ficticio 10 mg', 80);
        $this->consulta($patient, $doc, '2026-02-12 10:00:00', 'Diagnóstico ficticio uno', 'medicamento ficticio 10mg', 79);
        ClinicalResult::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $patient->id, 'consultation_id' => $c1->id,
            'title' => 'Estudio ficticio', 'numeric_value' => 182, 'unit' => 'mg/dL', 'reference_range' => '70-100',
            'observed_at' => '2026-01-10 08:00:00', 'file_id' => null,
        ]);

        $r = $this->actingAs($doc)->getJson("/v2/patients/{$patient->id}/graph-data")->assertOk();

        // Lo de siempre, intacto: nodos de consultas con sus hijos, aristas, categorías y cuentas.
        $r->assertJsonStructure([
            'nodes' => [['id', 'name', 'symbolSize', 'category', 'value', 'itemStyle']],
            'edges' => [['source', 'target']],
            'categories' => [['name', 'itemStyle']],
            'counts',
            'total',
        ]);
        $this->assertSame(['nodes', 'edges', 'categories', 'counts', 'total', 'mapa'], array_keys($r->json()));
        $r->assertJsonPath('counts.consultation', 2)
            ->assertJsonPath('counts.result', 1)
            ->assertJsonPath('total', 3)
            ->assertJsonCount(8, 'categories')
            ->assertJsonPath('nodes.0.value.type', 'consultation');
        $ids = array_column($r->json('nodes'), 'id');
        $this->assertContains("consultation_{$c1->id}", $ids);
        $this->assertContains("consultation_{$c1->id}_child_0", $ids);

        // La clave nueva.
        $r->assertJsonPath('mapa.version', 1)
            ->assertJsonPath('mapa.restricted_to_own_consultations', false)
            ->assertJsonCount(2, 'mapa.visits')
            ->assertJsonCount(1, 'mapa.diagnoses')
            ->assertJsonPath('mapa.diagnoses.0.start', '2026-01-10')
            ->assertJsonPath('mapa.diagnoses.0.end', '2026-02-12')
            ->assertJsonCount(1, 'mapa.treatment')
            ->assertJsonCount(2, 'mapa.treatment.0.variants')
            ->assertJsonPath('mapa.treatment.0.segments.0.kind', 'duration')
            ->assertJsonPath('mapa.studies.0.ref', 'result_'.ClinicalResult::first()->id)
            ->assertJsonPath('mapa.studies.0.out_of_range', 'alto')
            ->assertJsonPath('mapa.studies.0.visit_id', $c1->id)
            ->assertJsonCount(2, 'mapa.vitals.weight')
            // JSON no conserva el «.0»: -1.0 llega como -1.
            ->assertJsonPath('mapa.visits.1.changes.weight.delta', -1);
        // Una sola consulta (aunque tenga un solo diagnóstico) no basta para llamarla firme.
        $l = collect($r->json('mapa.links'))->firstWhere('to', 'study:results');
        $this->assertSame('doubtful', $l['strength']);
        $this->assertSame(1, $l['firm_visits']);
    }

    public function test_un_medico_limitado_no_recibe_diagnosticos_ni_medicamentos_de_consultas_ajenas(): void
    {
        $owner = $this->medico();
        $guest = $this->medico();
        $patient = $this->paciente($owner);
        $this->ligar($patient, $guest, viewAll: false, role: 'guest');

        $ajena = $this->consulta($patient, $owner, '2026-01-10 10:00:00', 'Diagnóstico ajeno', 'Medicamento ajeno 5 mg', 81);
        $propia = $this->consulta($patient, $guest, '2026-03-01 10:00:00', 'Diagnóstico propio', 'Medicamento propio 5 mg', 79);
        PatientAnthropometric::create(['patient_id' => $patient->id, 'recorded_by_user_id' => $owner->id, 'recorded_at' => '2026-02-01 09:00:00', 'weight_kg' => 95]);
        // Un resultado ligado a la consulta ajena: no debe ligarse a ninguna visita ni relación del limitado.
        ClinicalResult::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $patient->id, 'consultation_id' => $ajena->id,
            'title' => 'Estudio ficticio', 'observed_at' => '2026-01-10 08:00:00', 'file_id' => null,
        ]);

        $r = $this->actingAs($guest)->getJson("/v2/patients/{$patient->id}/graph-data")->assertOk();

        $mapa = $r->json('mapa');
        $this->assertTrue($mapa['restricted_to_own_consultations']);
        $this->assertSame([$propia->id], array_column($mapa['visits'], 'id'));
        $this->assertSame(['Diagnóstico propio'], array_column($mapa['diagnoses'], 'label'));
        $this->assertSame(['Medicamento propio 5 mg'], array_column($mapa['treatment'], 'label'));
        $this->assertSame([79.0], array_map('floatval', array_column($mapa['vitals']['weight'], 'value')));
        $this->assertNull($mapa['studies'][0]['visit_id']);
        $this->assertSame([], array_values(array_filter($mapa['links'], fn ($l) => $l['to'] === 'study:results')));

        $json = json_encode($mapa, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('ajeno', $json);

        // El que sí ve todo recibe las dos.
        $todo = $this->actingAs($owner)->getJson("/v2/patients/{$patient->id}/graph-data")->assertOk()->json('mapa');
        $this->assertFalse($todo['restricted_to_own_consultations']);
        $this->assertCount(2, $todo['visits']);
        $this->assertCount(2, $todo['diagnoses']);
        $this->assertCount(3, $todo['vitals']['weight']);
    }

    /** Funciones del mapa de antes que el mapa nuevo conserva (revisión del 28-nov). */
    public function test_nota_quirurgica_diagnostico_principal_y_sufijo_de_especialidad(): void
    {
        $doc = $this->medico();
        $patient = $this->paciente($doc);
        $c = Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $patient->id, 'created_by_user_id' => $doc->id,
            'consulted_at' => '2026-05-02 09:00:00', 'visit_kind' => 'SUBSECUENTE', 'specialty_code' => 'gyn',
        ]);
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => 'N80.0', 'description' => 'Diagnóstico ficticio principal', 'is_primary' => true]);
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => 'D25.9', 'description' => 'Diagnóstico ficticio secundario', 'is_primary' => false]);
        ConsultationSurgicalNote::create(['consultation_id' => $c->id, 'surgeon' => 'Cirujano ficticio', 'procedure_description' => '<p>Procedimiento ficticio de prueba</p>', 'diagnosis_post_op' => 'Diagnóstico posoperatorio ficticio']);

        $v = $this->actingAs($doc)->getJson("/v2/patients/{$patient->id}/graph-data")->assertOk()->json('mapa.visits.0');

        $this->assertSame('Consulta subsecuente (Ginecológica)', $v['title']);
        $this->assertSame('dx:icd10:N80.0', $v['primary_diagnosis']);
        $this->assertSame('Procedimiento ficticio de prueba', $v['surgical_note']['procedure']);
        $this->assertSame('Diagnóstico posoperatorio ficticio', $v['surgical_note']['diagnosis']);
    }

    public function test_medico_sin_relacion_con_el_paciente_no_recibe_nada(): void
    {
        $owner = $this->medico();
        $extraño = $this->medico();
        $patient = $this->paciente($owner);
        $this->consulta($patient, $owner, '2026-01-10 10:00:00', 'Diagnóstico ficticio', 'Medicamento ficticio 5 mg', 80);

        $this->actingAs($extraño)->getJson("/v2/patients/{$patient->id}/graph-data")->assertNotFound();
    }

    public function test_paciente_sin_nada_trae_un_mapa_vacio(): void
    {
        $doc = $this->medico();
        $patient = $this->paciente($doc);

        $this->actingAs($doc)->getJson("/v2/patients/{$patient->id}/graph-data")
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonCount(0, 'mapa.visits')
            ->assertJsonCount(0, 'mapa.diagnoses')
            ->assertJsonCount(0, 'mapa.treatment')
            ->assertJsonCount(0, 'mapa.studies');
    }
}
