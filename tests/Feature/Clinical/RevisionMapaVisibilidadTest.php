<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Services\PatientTimelineService;
use App\Models\BiosignalStudy;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationPrescription;
use App\Models\ConsultationStudyOrder;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAnthropometric;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Casos de la revisión independiente del mapa clínico (28-nov-2026, `revisiones/mapa-clinico.md`): visibilidad del
 * médico limitado, 404 por acceso vencido u otra organización, borrados lógicos y costo con 50 consultas.
 * Los estudios de consultas ajenas siguen llegando (N-1): lo decide el dueño para todo el expediente, no este mapa.
 * Datos 100 % ficticios.
 */
class RevisionMapaVisibilidadTest extends TestCase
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
        $this->org = Organization::create(['name' => 'Clínica Ficticia R', 'slug' => 'clinica-ficticia-r', 'status' => 'active']);
    }

    private function medico(?Organization $org = null): User
    {
        $org ??= $this->org;
        $user = User::factory()->create([
            'current_organization_id' => $org->id,
            'email_verified_at' => now(),
            'password_changed_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $user->assignRole('Médico');
        $org->users()->attach($user->id, ['role' => 'doctor']);

        return $user;
    }

    private function ligar(Patient $p, User $u, bool $viewAll = true, string $role = 'owner', $expira = null): void
    {
        $p->doctors()->syncWithoutDetaching([$u->id => [
            'role' => $role,
            'permissions' => json_encode(['view_all_consultations' => $viewAll]),
            'granted_by_user_id' => $u->id,
            'access_granted_at' => now(),
            'access_expires_at' => $expira,
        ]]);
    }

    private function paciente(User $owner): Patient
    {
        $p = Patient::factory()->create([
            'organization_id' => $this->org->id, 'created_by_user_id' => $owner->id,
            'first_name' => 'Ficticio', 'paternal_last_name' => 'Revision', 'sex' => 'F', 'birth_date' => '1975-02-03',
        ]);
        $this->ligar($p, $owner);

        return $p;
    }

    private function consulta(Patient $p, User $autor, string $when, array $dx, array $rx, array $attrs = []): Consultation
    {
        $c = Consultation::factory()->create($attrs + [
            'organization_id' => $this->org->id, 'patient_id' => $p->id, 'created_by_user_id' => $autor->id,
            'consulted_at' => $when, 'visit_kind' => 'SUBSECUENTE', 'weight_kg' => null, 'bp_systolic' => null, 'bp_diastolic' => null,
        ]);
        foreach ($dx as $d) {
            ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => $d[0], 'description' => $d[1], 'is_primary' => true]);
        }
        foreach ($rx as $r) {
            ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => $r, 'dosage' => '1 tab', 'frequency' => 'c/24 h', 'duration' => '30 días']);
        }

        return $c;
    }

    public function test_limitado_no_recibe_nada_clinico_de_consultas_ajenas_salvo_estudios(): void
    {
        $owner = $this->medico();
        $guest = $this->medico();
        $p = $this->paciente($owner);
        $this->ligar($p, $guest, viewAll: false, role: 'guest');

        $ajena1 = $this->consulta($p, $owner, '2026-01-10 10:00:00', [['Z99.1', 'Diagnostico AJENOUNO']], ['Farmaco AJENOUNO 5 mg'],
            ['weight_kg' => 91, 'bp_systolic' => 150, 'bp_diastolic' => 95, 'reason' => 'Motivo AJENOUNO']);
        ConsultationStudyOrder::create(['consultation_id' => $ajena1->id, 'study_name' => 'Estudio pedido AJENOUNO']);
        // La consulta propia repite un diagnóstico que el titular ya había anotado.
        $propia = $this->consulta($p, $guest, '2026-03-01 10:00:00', [['Z99.1', 'Diagnostico comun'], ['Z00.0', 'Diagnostico PROPIO']], ['Farmaco PROPIO 5 mg'], ['weight_kg' => 80]);
        $ajena2 = $this->consulta($p, $owner, '2026-04-01 10:00:00', [['Z99.2', 'Diagnostico AJENODOS']], ['Farmaco AJENODOS 5 mg'], ['weight_kg' => 92]);
        PatientAnthropometric::create(['patient_id' => $p->id, 'recorded_by_user_id' => $owner->id, 'recorded_at' => '2026-02-01 09:00:00', 'weight_kg' => 93]);
        PatientAnthropometric::create(['patient_id' => $p->id, 'recorded_by_user_id' => null, 'recorded_at' => '2026-02-15 09:00:00', 'weight_kg' => 94]);
        ClinicalResult::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $p->id, 'consultation_id' => $ajena1->id,
            'title' => 'Resultado AJENOUNO', 'numeric_value' => 250, 'unit' => 'mg/dL', 'reference_range' => '70-100',
            'observed_at' => '2026-01-10 08:00:00', 'file_id' => null,
        ]);
        BiosignalStudy::create(['patient_id' => $p->id, 'consultation_id' => $ajena2->id, 'status' => 'ready', 'original_filename' => 'ecg-AJENODOS.xml', 'file_type' => 'xml', 'specialty' => 'cardiologia', 'organization_id' => $this->org->id, 'storage_path' => 'ficticio/ecg.xml', 'uploaded_by' => $owner->id]);

        $r = $this->actingAs($guest)->getJson("/v2/patients/{$p->id}/graph-data")->assertOk();
        $mapa = $r->json('mapa');

        $this->assertTrue($mapa['restricted_to_own_consultations']);
        $this->assertSame([$propia->id], array_column($mapa['visits'], 'id'));
        $this->assertSame([80.0], array_map('floatval', array_column($mapa['vitals']['weight'], 'value')));
        $this->assertSame([], $mapa['vitals']['bp']);

        // Lo clínico de consultas ajenas (diagnósticos, recetas, motivo, órdenes) no está en ninguna parte de `mapa`
        // fuera de `studies`.
        $sinEstudios = $mapa;
        unset($sinEstudios['studies']);
        $json = json_encode($sinEstudios, JSON_UNESCAPED_UNICODE);
        foreach (['AJENOUNO', 'AJENODOS', '"value":91', '"value":92', '"value":93', '"value":94', '"value":150', '"visit_id":'.$ajena1->id.',', '"visit_id":'.$ajena2->id.','] as $aguja) {
            $this->assertStringNotContainsString($aguja, $json, $aguja);
        }
        foreach ($mapa['visits'] as $v) {
            $this->assertNull($v['changes']['previous_rx_visit_id']);
        }
        // «Primera vez que se anota» es relativo a lo que él ve: el diagnóstico Z99.1 del titular sale como nuevo.
        $this->assertContains('dx:icd10:Z99.1', $mapa['visits'][0]['changes']['dx_new']);

        // Los estudios de consultas ajenas SÍ llegan, con valor y aviso de fuera de rango, sin visita ni relación.
        $porRef = array_column($mapa['studies'], null, 'ref');
        $res = ClinicalResult::first();
        $this->assertSame('Resultado AJENOUNO', $porRef['result_'.$res->id]['title']);
        $this->assertSame(250.0, (float) $porRef['result_'.$res->id]['value']);
        $this->assertSame('alto', $porRef['result_'.$res->id]['out_of_range']);
        $this->assertNull($porRef['result_'.$res->id]['visit_id']);
        $this->assertSame([], array_values(array_filter($mapa['links'], fn ($l) => str_starts_with($l['to'], 'study:'))));

        // Igual que en las claves de antes (comportamiento previo): `nodes` ya trae el resultado y el id de la consulta ajena.
        $nodo = collect($r->json('nodes'))->firstWhere('id', 'result_'.$res->id);
        $this->assertNotNull($nodo);
        $this->assertSame($ajena1->id, $nodo['value']['raw']['consultation_id']);
        // Y las claves de antes no traen las consultas ajenas.
        $this->assertSame([$propia->id], array_values(array_map(fn ($n) => $n['value']['id'], array_filter($r->json('nodes'), fn ($n) => ($n['value']['type'] ?? '') === 'consultation'))));
    }

    public function test_acceso_vencido_otra_organizacion_y_sin_relacion_dan_404(): void
    {
        $owner = $this->medico();
        $p = $this->paciente($owner);
        $this->consulta($p, $owner, '2026-01-10 10:00:00', [['Z99.1', 'Dx']], ['Rx 5 mg']);

        $vencido = $this->medico();
        $this->ligar($p, $vencido, viewAll: true, role: 'guest', expira: now()->subDay());
        $this->actingAs($vencido)->getJson("/v2/patients/{$p->id}/graph-data")->assertNotFound();

        $otraOrg = Organization::create(['name' => 'Otra Ficticia', 'slug' => 'otra-ficticia', 'status' => 'active']);
        $ajeno = $this->medico($otraOrg);
        $this->ligar($p, $ajeno, viewAll: true); // aunque tenga pivote, otra organización
        $this->actingAs($ajeno)->getJson("/v2/patients/{$p->id}/graph-data")->assertNotFound();
    }

    public function test_borrados_logicos_no_entran_al_mapa(): void
    {
        $owner = $this->medico();
        $p = $this->paciente($owner);
        $c1 = $this->consulta($p, $owner, '2026-01-10 10:00:00', [['Z99.1', 'Dx vigente']], ['Rx vigente 5 mg', 'Rx BORRADA 5 mg']);
        $c2 = $this->consulta($p, $owner, '2026-02-10 10:00:00', [['Z99.9', 'Dx CONSULTABORRADA']], ['Rx CONSULTABORRADA 5 mg']);
        ConsultationPrescription::where('medication', 'Rx BORRADA 5 mg')->first()->delete();
        $c2->delete();

        $mapa = $this->actingAs($owner)->getJson("/v2/patients/{$p->id}/graph-data")->assertOk()->json('mapa');
        $json = json_encode($mapa, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('BORRADA', $json);
        $this->assertCount(1, $mapa['visits']);
    }

    /** Costo: consultas SQL y tamaño de la respuesta con 50 consultas. */
    public function test_costo_con_cincuenta_consultas(): void
    {
        $owner = $this->medico();
        $p = $this->paciente($owner);
        for ($i = 0; $i < 50; $i++) {
            $c = $this->consulta($p, $owner, now()->subDays(50 * 7 - $i * 7)->format('Y-m-d 10:00:00'),
                [['E11.9', 'Diabetes tipo 2'], ['I10', 'Hipertensión'], ['Z0'.($i % 10), 'Dx variable '.$i]],
                ['Metformina 850 mg', 'Losartán 50 mg', 'Atorvastatina 20 mg', 'Paracetamol '.($i % 5).'00 mg'],
                ['weight_kg' => 80 + ($i % 5), 'bp_systolic' => 120 + $i % 10, 'bp_diastolic' => 80]);
            ConsultationStudyOrder::create(['consultation_id' => $c->id, 'study_name' => 'Química sanguínea']);
            ClinicalResult::factory()->create([
                'organization_id' => $this->org->id, 'patient_id' => $p->id, 'consultation_id' => $c->id,
                'title' => 'Glucosa', 'numeric_value' => 90 + $i, 'unit' => 'mg/dL', 'reference_range' => '70-100',
                'observed_at' => $c->consulted_at->format('Y-m-d 08:00:00'), 'file_id' => null,
            ]);
        }

        $this->actingAs($owner);
        // Calentar (rol, organización, etc.).
        $this->getJson("/v2/patients/{$p->id}/graph-data")->assertOk();

        $n = 0;
        DB::listen(function () use (&$n) { $n++; });
        $this->getJson("/v2/patients/{$p->id}/graph-data")->assertOk();
        $total = $n;

        $pf = $p->fresh();
        $n = 0;
        $mapa = app(PatientTimelineService::class)->getClinicalMap($pf, true, $owner->id);
        $soloMapa = $n;

        $this->assertCount(50, $mapa['visits']);
        $this->assertGreaterThan(0, $total);

        // Sin N+1: el número de consultas del mapa no depende del número de consultas del paciente.
        $this->assertLessThanOrEqual(15, $soloMapa);
    }
}
