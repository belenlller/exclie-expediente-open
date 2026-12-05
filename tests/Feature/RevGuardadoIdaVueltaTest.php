<?php

namespace Tests\Feature;

use App\Domain\Clinical\Actions\ApplyVoiceDictationToConsultationAction;
use App\Domain\Clinical\Actions\SaveVoiceDictationSessionAction;
use App\Domain\Clinical\Actions\UpdateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Models\Consultation;
use App\Models\ConsultationOrder;
use App\Models\ConsultationVersion;
use App\Models\Doctor;
use App\Models\MedicalCatalog;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión independiente de prog/consultas-guardado (2026-11-28). Se queda en la rama por encargo de Auditoría.
 * Datos 100 % ficticios. Cada prueba deja su diferencia en REV_LOG para el informe.
 */
class RevGuardadoIdaVueltaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Doctor $doctorRow;

    private Patient $patient;

    private const CHILD_TABLES = [
        'consultation_diagnoses', 'consultation_prescriptions', 'consultation_orders',
        'consultation_study_orders', 'consultation_vaccines', 'consultation_surgical_notes',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
        Role::findOrCreate('Médico', 'web');
        foreach (['editar consulta', 'ver consultas', 'crear consulta'] as $p) {
            Permission::findOrCreate($p, 'web');
            Role::findByName('Médico', 'web')->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org Rev', 'slug' => 'org-rev', 'status' => 'active']);
        $this->doctor = $this->makeUser();
        $this->doctorRow = Doctor::create(['organization_id' => $this->org->id, 'user_id' => $this->doctor->id, 'first_name' => 'Médica', 'paternal_last_name' => 'Ficticia']);
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function makeUser(): User
    {
        $u = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $u->assignRole('Médico');
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function log(string $title, mixed $data): void
    {
        $f = getenv('REV_LOG');
        if ($f) {
            file_put_contents($f, "### {$title}\n".json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n\n", FILE_APPEND);
        }
    }

    /** Consulta con todos sus hijos; valores con ceros, acentos, emoji y datos de importador. */
    private function fullConsultation(string $age = '-1 hours', array $attrs = []): Consultation
    {
        $c = Consultation::factory()->create($attrs + [
            'organization_id' => $this->org->id,
            'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id,
            'doctor_id' => $this->doctorRow->id,
            'consulted_at' => '2026-11-20 10:30:45',
            'visit_kind' => 'SUBSECUENTE',
            'clinic_or_hospital' => 'Clínica Ficticia Ñandú',
            'consult_charge' => 0,
            'pulse' => 0,
            'bp_systolic' => 120,
            'bp_diastolic' => 0,
            'respiratory_rate' => 16,
            'temperature_c' => 36.5,
            'oxygen_saturation' => 0,
            'glucose_mg_dl' => 0,
            'weight_kg' => 70.5,
            'height_m' => 1.65,
            'bmi' => 26.1,
            'reason' => 'Revisión anual 🩺',
            'subjective' => "Refiere cefalea\nsin náusea",
            'objective' => 'Sin hallazgos',
            'assessment' => 'Sano',
            'plan' => 'PLAN ORIGINAL',
            'extra_notes' => 'Indicaciones: hidratación',
            'review_of_systems' => 'Negado',
            'physical_exam' => 'Normal',
            'specialty_code' => 'gyn',
            'specialty_data' => ['gyn' => ['fum' => '2026-10-01', 'regular' => true, 'ciclos' => 0, 'nota' => '']],
            'specialty_visual_data' => ['marcas' => [['x' => 0, 'y' => 1]]],
        ]);
        DB::table('consultations')->where('id', $c->id)->update(['created_at' => now()->modify($age), 'legacy_id' => 777, 'allergy_status' => 'denied']);

        $cat = MedicalCatalog::create(['code' => 'E11.9', 'description' => 'Diabetes mellitus tipo 2 (texto viejo)', 'type' => 'CIE10']);
        DB::table('consultation_diagnoses')->insert([
            ['consultation_id' => $c->id, 'code_system' => 'custom', 'code' => 'PERSONAL', 'description' => 'Dx secundario', 'is_primary' => 0, 'notes' => null, 'medical_catalog_id' => null, 'created_at' => now(), 'updated_at' => now()],
            ['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => 'E11.9', 'description' => 'Diabetes mellitus tipo 2 (texto viejo)', 'is_primary' => 1, 'notes' => 'Nota Dx', 'medical_catalog_id' => $cat->id, 'created_at' => now(), 'updated_at' => now()],
            ['consultation_id' => $c->id, 'code_system' => 'icd11', 'code' => 'BA00', 'description' => 'Hipertensión esencial', 'is_primary' => 0, 'notes' => null, 'medical_catalog_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        // El catálogo cambia de texto después: editar no debe traer el texto nuevo.
        $cat->update(['description' => 'Diabetes mellitus tipo 2 (texto NUEVO del catálogo)']);

        DB::table('consultation_prescriptions')->insert([
            ['consultation_id' => $c->id, 'medication' => 'Clonazepam 2 mg', 'dosage' => '1 tableta', 'frequency' => 'cada 24 h', 'duration' => '30 días', 'notes' => 'Antes de dormir', 'route' => 'Oral', 'presentation' => 'Tabletas', 'controlled_group' => 'II', 'legacy_id' => 9001, 'created_at' => now(), 'updated_at' => now()],
            ['consultation_id' => $c->id, 'medication' => 'Paracetamol 500 mg', 'dosage' => getenv('REV_SHORT') ? 'Una tableta cada ocho horas' : str_repeat('Una tableta cada ocho horas. ', 11), 'frequency' => null, 'duration' => null, 'notes' => null, 'route' => null, 'presentation' => null, 'controlled_group' => null, 'legacy_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('consultation_orders')->insert([
            ['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>', 'notes' => 'Ayuno', 'legacy_id' => 501, 'created_at' => now(), 'updated_at' => now()],
            ['consultation_id' => $c->id, 'type' => 'Gabinete', 'content' => '<p>Radiografía de tórax</p>', 'notes' => null, 'legacy_id' => 502, 'created_at' => now(), 'updated_at' => now()],
            ['consultation_id' => $c->id, 'type' => 'Otro', 'content' => '<p>Interconsulta a nutrición</p>', 'notes' => null, 'legacy_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('consultation_study_orders')->insert([
            ['consultation_id' => $c->id, 'study_name' => 'Química sanguínea', 'instructions' => 'Ayuno 8 h', 'type' => 'Laboratorio', 'created_at' => now(), 'updated_at' => now()],
            ['consultation_id' => $c->id, 'study_name' => 'Ultrasonido pélvico', 'instructions' => null, 'type' => 'Gabinete', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('consultation_vaccines')->insert([
            ['consultation_id' => $c->id, 'vaccine_name' => 'Influenza', 'dose_type' => '1ra Dosis', 'application_date' => '2026-11-20', 'notes' => null, 'lot_number' => 'L-123', 'expiry_date' => '2027-05-01', 'manufacturer' => 'Fabricante Ficticio', 'vaccine_code' => 'FLU', 'created_at' => now(), 'updated_at' => now()],
            ['consultation_id' => $c->id, 'vaccine_name' => 'Tétanos (importada)', 'dose_type' => getenv('REV_BASE') ? 'Refuerzo' : '', 'application_date' => '2025-01-15', 'notes' => null, 'lot_number' => null, 'expiry_date' => null, 'manufacturer' => null, 'vaccine_code' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('consultation_surgical_notes')->insert([
            'consultation_id' => $c->id, 'surgeon' => 'Cirujano Ficticio', 'anesthesiologist' => 'Anestesióloga Ficticia', 'assistants' => 'Ayudante 1',
            'diagnosis_pre_op' => 'Apendicitis', 'diagnosis_post_op' => 'Apendicitis aguda', 'surgery_time' => 0,
            'findings' => 'Apéndice inflamado', 'procedure_description' => 'Apendicectomía', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $c->refresh();
    }

    private function snap(int $cid): array
    {
        $c = (array) DB::table('consultations')->where('id', $cid)->first();
        unset($c['updated_at']);
        $out = ['consultation' => $c];
        foreach (self::CHILD_TABLES as $t) {
            $out[$t] = DB::table($t)->where('consultation_id', $cid)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        }

        return $out;
    }

    /** Diferencias campo por campo; en los hijos compara contenido (sin id ni fechas) y aparte los ids. */
    private function diff(array $before, array $after): array
    {
        $d = [];
        foreach ($before['consultation'] as $k => $v) {
            if ((string) $v !== (string) ($after['consultation'][$k] ?? null) || ($v === null) !== (($after['consultation'][$k] ?? null) === null)) {
                $d['consultation'][$k] = [$v, $after['consultation'][$k] ?? null];
            }
        }
        foreach (self::CHILD_TABLES as $t) {
            $strip = fn ($rows) => array_map(function ($r) {
                unset($r['id'], $r['created_at'], $r['updated_at']);

                return $r;
            }, $rows);
            $live = fn ($rows) => array_values(array_filter($rows, fn ($r) => ($r['deleted_at'] ?? null) === null));
            $b = $strip($live($before[$t]));
            $a = $strip($live($after[$t]));
            if ($b !== $a) {
                $d[$t]['antes'] = $b;
                $d[$t]['despues'] = $a;
            }
            $bi = array_column($live($before[$t]), 'id');
            $ai = array_column($live($after[$t]), 'id');
            if ($bi !== $ai) {
                $d[$t]['ids'] = [$bi, $ai];
            }
            $soft = array_values(array_filter($after[$t], fn ($r) => ($r['deleted_at'] ?? null) !== null));
            if ($soft) {
                $d[$t]['borrado_logico'] = array_column($soft, 'id');
            }
        }

        return $d;
    }

    /** Props reales de la pantalla Editar tal como llegan al navegador. */
    private function editProps(Consultation $c): array
    {
        $res = $this->actingAs($this->doctor)->get(route('v2.consultations.edit', $c));
        $res->assertOk();

        return json_decode(json_encode($res->viewData('page')['props']), true);
    }

    private static function jsOr(mixed $v, mixed $fallback): mixed
    {
        return ($v === null || $v === '' || $v === false || $v === 0 || $v === 0.0) ? $fallback : $v;
    }

    /** Lo que arma Pages/V2/Consultations/Edit.vue (HEAD 75bd6721) en su useForm. */
    private function headEditPayload(array $props, bool $old = false): array
    {
        $js = $props['consultation'];
        $or = fn ($v, $f) => self::jsOr($v, $f);
        $diagnoses = $js['diagnoses'] ?? [];
        if (! $old) {
            usort($diagnoses, fn ($a, $b) => (int) (bool) $b['is_primary'] - (int) (bool) $a['is_primary']);
        }
        $map = ['icd10' => 'CIE10', 'icd11' => 'CIE11', 'custom' => 'PERSONAL'];
        $first = $js['orders'][0] ?? null;
        $sn = $js['surgical_note'] ?? null;
        $m = [];
        preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/', (string) $js['consulted_at'], $m);
        $vital = fn ($k) => $old ? $or($js[$k] ?? null, null) : ($js[$k] ?? null);

        $p = [
            'edit_reason' => '',
            'patient_id' => $js['patient_id'],
            'doctor_id' => $js['doctor_id'],
            'consulted_at' => $m ? "{$m[1]}T{$m[2]}" : $js['consulted_at'],
            'visit_kind' => $or($js['visit_kind'] ?? null, ''),
            'clinic_or_hospital' => $or($js['clinic_or_hospital'] ?? null, ''),
            'consult_charge' => $vital('consult_charge'),
        ];
        if (! $old) {
            $p = ['medical_order_id' => $first['id'] ?? null] + $p;
        }
        foreach (['pulse', 'bp_systolic', 'bp_diastolic', 'respiratory_rate', 'temperature_c', 'oxygen_saturation', 'glucose_mg_dl', 'weight_kg', 'height_m', 'bmi'] as $k) {
            $p[$k] = $vital($k);
        }
        foreach (['reason', 'subjective', 'objective', 'assessment', 'plan', 'extra_notes', 'review_of_systems', 'physical_exam', 'medical_notes', 'external_pacs_link'] as $k) {
            $p[$k] = $or($js[$k] ?? null, '');
        }
        $p['photos'] = [];
        $p['diagnoses'] = array_map(fn ($d) => [
            'id' => $d['medical_catalog_id'], 'code' => $d['code'], 'description' => $d['description'],
            'type' => $map[$d['code_system']] ?? 'PERSONAL', 'notes' => $or($d['notes'], null),
            'mapped_cie10_code' => $or($d['medical_catalog']['mapped_cie10_code'] ?? null, null),
            'mapped_cie11_code' => $or($d['medical_catalog']['mapped_cie11_code'] ?? null, null),
        ], $diagnoses);
        $p['prescriptions'] = array_map(fn ($x) => [
            'medication' => $x['medication'], 'medication_id' => $x['medication_id'],
            'dosage' => $or($x['dosage'], ''), 'frequency' => $or($x['frequency'], ''), 'duration' => $or($x['duration'], ''),
            'notes' => $or($x['notes'], ''), 'route' => $or($x['route'], null), 'presentation' => $or($x['presentation'], null),
            'controlled_group' => $or($x['controlled_group'], null),
        ], $js['prescriptions'] ?? []);
        $p['medical_order'] = ['type' => $or($first['type'] ?? null, 'Laboratorio'), 'content' => $or($first['content'] ?? null, ''), 'notes' => $or($first['notes'] ?? null, '')];
        $p['vaccines'] = array_map(fn ($v) => [
            'vaccine_name' => $v['vaccine_name'], 'dose_type' => $or($v['dose_type'], null), 'application_date' => $or($v['application_date'], null),
            'notes' => $or($v['notes'], null), 'lot_number' => $or($v['lot_number'], null), 'expiry_date' => $or($v['expiry_date'], null),
            'manufacturer' => $or($v['manufacturer'], null), 'vaccine_code' => $or($v['vaccine_code'], null),
        ], $js['vaccines'] ?? []);
        $p['surgical_note'] = [
            'surgeon' => $or($sn['surgeon'] ?? null, ''), 'anesthesiologist' => $or($sn['anesthesiologist'] ?? null, ''),
            'assistants' => $or($sn['assistants'] ?? null, ''), 'diagnosis_pre_op' => $or($sn['diagnosis_pre_op'] ?? null, ''),
            'diagnosis_post_op' => $or($sn['diagnosis_post_op'] ?? null, ''), 'surgery_time' => $sn['surgery_time'] ?? null,
            'findings' => $or($sn['findings'] ?? null, ''), 'procedure_description' => $or($sn['procedure_description'] ?? null, ''),
        ];
        $p['specialty_code'] = $or($js['specialty_code'] ?? null, null);
        $p['specialty_data'] = $or($js['specialty_data'] ?? null, null);
        $p['specialty_visual_data'] = $or($js['specialty_visual_data'] ?? null, null);

        return $p;
    }

    /** Lo que manda el diálogo corto de Pages/V2/Patients/Consultations/Index.vue al editar una fila. */
    private function dialogPayload(Consultation $c): array
    {
        $res = $this->actingAs($this->doctor)->get(route('v2.patients.consultations.index', $this->patient));
        $res->assertOk();
        $props = json_decode(json_encode($res->viewData('page')['props']), true);
        $row = collect($props['consultations'])->firstWhere('id', $c->id);
        $or = fn ($v, $f) => self::jsOr($v, $f);
        $date = substr(str_replace(' ', 'T', (string) $row['consulted_at']), 0, 16);

        return [
            'doctor_id' => $row['doctor_id'] ?? null,
            'consulted_at' => str_replace('T', ' ', $date),
            'visit_kind' => $or($row['visit_kind'], 'PRIMERA_VEZ'),
            'clinic_or_hospital' => $or($row['clinic_or_hospital'], ''),
            'consult_charge' => $row['consult_charge'] ?? null,
            'reason' => $or($row['reason'], ''),
            'subjective' => $or($row['subjective'], ''),
            'objective' => $or($row['objective'], ''),
            'assessment' => $or($row['assessment'], ''),
            'plan' => $or($row['plan'], ''),
        ];
    }

    // ───────────────────────── 1. Ida y vuelta ─────────────────────────

    public function test_edicion_completa_sin_tocar_nada(): void
    {
        $c = $this->fullConsultation();
        $before = $this->snap($c->id);
        $payload = $this->headEditPayload($this->editProps($c));
        $this->log('payload Edit.vue HEAD', $payload);

        $res = $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), $payload);
        $this->log('edit sin tocar: status', [$res->getStatusCode(), $res->getStatusCode() === 422 ? $res->json('errors') : null]);
        $res->assertRedirect();

        $d = $this->diff($before, $this->snap($c->id));
        $this->log('edit sin tocar: diferencias', $d);
        $this->assertSame(1, ConsultationVersion::where('consultation_id', $c->id)->count());
        $this->assertArrayNotHasKey('consultation', $d, 'la fila de la consulta cambió');
    }

    public function test_edicion_completa_tocando_solo_el_plan(): void
    {
        $c = $this->fullConsultation();
        $before = $this->snap($c->id);
        $payload = $this->headEditPayload($this->editProps($c));
        $payload['plan'] = 'PLAN CORREGIDO';

        $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), $payload)->assertRedirect();

        $d = $this->diff($before, $this->snap($c->id));
        $this->log('edit tocando plan: diferencias', $d);
        $this->assertSame(['plan' => ['PLAN ORIGINAL', 'PLAN CORREGIDO']], $d['consultation'] ?? []);
    }

    public function test_pantalla_vieja_sin_campos_nuevos(): void
    {
        $c = $this->fullConsultation();
        $before = $this->snap($c->id);
        $payload = $this->headEditPayload($this->editProps($c), old: true);
        $this->log('payload Edit.vue a87eccb2', $payload);

        $res = $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), $payload);
        $this->log('pantalla vieja: status', [$res->getStatusCode(), $res->getStatusCode() === 422 ? $res->json('errors') : null]);

        $d = $this->diff($before, $this->snap($c->id));
        $this->log('pantalla vieja sin tocar: diferencias', $d);
        $this->assertTrue(true);
    }

    public function test_dialogo_corto_sin_tocar_y_tocando_plan(): void
    {
        $c = $this->fullConsultation();
        $before = $this->snap($c->id);
        $payload = $this->dialogPayload($c);
        $this->log('payload diálogo corto', $payload);
        $res = $this->actingAs($this->doctor)->putJson(route('v2.patients.consultations.update', [$this->patient, $c]), $payload);
        $this->log('diálogo sin tocar: status', [$res->getStatusCode(), $res->getStatusCode() === 422 ? $res->json('errors') : null]);
        $this->log('diálogo sin tocar: diferencias', $this->diff($before, $this->snap($c->id)));

        $payload['plan'] = 'PLAN DIÁLOGO';
        $this->actingAs($this->doctor)->putJson(route('v2.patients.consultations.update', [$this->patient, $c]), $payload);
        $this->log('diálogo tocando plan: diferencias', $this->diff($before, $this->snap($c->id)));
        $this->assertTrue(true);
    }

    public function test_dialogo_corto_quitar_medico(): void
    {
        $c = $this->fullConsultation();
        $payload = $this->dialogPayload($c);
        $payload['doctor_id'] = null;
        $res = $this->actingAs($this->doctor)->putJson(route('v2.patients.consultations.update', [$this->patient, $c]), $payload);
        $this->log('diálogo quitar médico', ['status' => $res->getStatusCode(), 'doctor_id' => $c->refresh()->doctor_id]);

        // ¿La sigue viendo y editando su creador? ¿Aparece en la lista?
        $this->log('quitar médico: visibilidad', [
            'visibleTo_creador' => Consultation::visibleTo($this->doctor)->whereKey($c->id)->exists(),
            'puede_editar_creador' => $this->doctor->can('update', $c->refresh()),
            'show' => $this->actingAs($this->doctor)->get(route('v2.consultations.show', $c))->getStatusCode(),
            'index_global' => $this->actingAs($this->doctor)->get(route('v2.consultations.index'))->getStatusCode(),
            'print_receta' => $this->actingAs($this->doctor)->get(route('v2.consultations.print-prescription', $c))->getStatusCode(),
        ]);
        $this->assertTrue(true);
    }

    // ───────────────────────── 3. Órdenes ─────────────────────────

    public function test_orden_ajena_por_medical_order_id(): void
    {
        $c = $this->fullConsultation();
        $otra = $this->fullConsultation();
        $ajena = ConsultationOrder::where('consultation_id', $otra->id)->orderBy('id')->first();
        $beforeOtra = $this->snap($otra->id);
        $before = $this->snap($c->id);

        // 1) corregir la orden ajena con texto
        $payload = $this->headEditPayload($this->editProps($c));
        $payload['medical_order_id'] = $ajena->id;
        $payload['medical_order']['content'] = '<p>Texto inyectado</p>';
        $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), $payload)->assertRedirect();
        // 2) vaciar la orden ajena (intento de borrado)
        $payload['medical_order']['content'] = '<p><br></p>';
        $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), $payload)->assertRedirect();

        $this->log('orden ajena: otra consulta', $this->diff($beforeOtra, $this->snap($otra->id)));
        $this->log('orden ajena: esta consulta', $this->diff($before, $this->snap($c->id)));
        $this->assertSame([], $this->diff($beforeOtra, $this->snap($otra->id)));
    }

    public function test_ordenes_vacia_solo_imagen_y_pantalla_vieja(): void
    {
        $c = $this->fullConsultation();
        $before = $this->snap($c->id);
        $payload = $this->headEditPayload($this->editProps($c));
        $payload['medical_order']['content'] = '<p><img src="data:image/png;base64,iVBORw0KGgo="></p>';
        $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), $payload)->assertRedirect();
        $this->log('orden solo imagen', $this->diff($before, $this->snap($c->id)));

        foreach (['<p><br></p>', '<p> &nbsp; </p>', '', '<p><br></p><ul><li><br></li></ul>', '<iframe class="ql-video" src="https://example.invalid/v"></iframe>'] as $blank) {
            $c2 = $this->fullConsultation();
            $b2 = $this->snap($c2->id);
            $p2 = $this->headEditPayload($this->editProps($c2));
            $p2['medical_order']['content'] = $blank;
            $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c2), $p2)->assertRedirect();
            $this->log('orden vaciada con '.json_encode($blank), $this->diff($b2, $this->snap($c2->id))['consultation_orders'] ?? 'sin cambios en órdenes');
        }

        // Pantalla vieja: sin medical_order_id, corrige la primera por id
        $c3 = $this->fullConsultation();
        $b3 = $this->snap($c3->id);
        $p3 = $this->headEditPayload($this->editProps($c3), old: true);
        $p3['medical_order']['content'] = '<p>Biometría hemática completa</p>';
        $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c3), $p3)->assertRedirect();
        $this->log('pantalla vieja corrige la primera', $this->diff($b3, $this->snap($c3->id))['consultation_orders'] ?? 'sin cambios');

        // Consulta sin órdenes: pantalla nueva manda medical_order_id null y contenido vacío
        $c4 = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id, 'consulted_at' => '2026-11-20 09:00:00']);
        $p4 = $this->headEditPayload($this->editProps($c4));
        $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c4), $p4)->assertRedirect();
        $this->log('consulta sin órdenes tras editar', DB::table('consultation_orders')->where('consultation_id', $c4->id)->count());

        // Orden en forma de lista (cliente que manda varias): ¿se duplican?
        $c5 = $this->fullConsultation();
        $p5 = $this->headEditPayload($this->editProps($c5));
        unset($p5['medical_order_id']);
        $p5['medical_order'] = array_map(fn ($o) => ['type' => $o['type'], 'content' => $o['content'], 'notes' => $o['notes']], ConsultationOrder::where('consultation_id', $c5->id)->orderBy('id')->get()->toArray());
        $res = $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c5), $p5);
        $this->log('lista de órdenes reenviada', ['status' => $res->getStatusCode(), 'ordenes_vivas' => ConsultationOrder::where('consultation_id', $c5->id)->count()]);
        $this->assertTrue(true);
    }

    // ───────────────────────── 4. Validación ─────────────────────────

    public function test_validacion_relajada_y_maximos(): void
    {
        $results = [];
        $send = function (Consultation $c, array $changes) {
            $p = $this->headEditPayload($this->editProps($c));
            foreach ($changes as $k => $v) {
                data_set($p, $k, $v);
            }
            $r = $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), $p);

            return $r->getStatusCode() === 422 ? array_keys($r->json('errors')) : $r->getStatusCode();
        };

        $imp = $this->fullConsultation('-1 hours', ['specialty_code' => 'GINECO_IMPORTADA']);
        DB::table('consultations')->where('id', $imp->id)->update(['temperature_c' => 27.5, 'weight_kg' => 650.00, 'pulse' => 350]);
        $results['importada sin tocar'] = $send($imp->refresh(), []);
        $results['importada: temp 27.6 (nuevo inválido)'] = $send($imp->refresh(), ['temperature_c' => '27.6']);
        $results['importada: temp "27.50" (mismo)'] = $send($imp->refresh(), ['temperature_c' => '27.50']);
        $results['importada: temp 27.50004 (casi igual)'] = $send($imp->refresh(), ['temperature_c' => 27.50004]);
        $results['importada: pulso 350.00005 (casi igual)'] = $send($imp->refresh(), ['pulse' => 350.00005]);
        $results['importada: especialidad XYZ'] = $send($imp->refresh(), ['specialty_code' => 'XYZ']);
        $ok = $this->fullConsultation();
        $results['gyn → GINECO_IMPORTADA'] = $send($ok, ['specialty_code' => 'GINECO_IMPORTADA']);
        $results['reason 2001 chars nuevo'] = $send($ok->refresh(), ['reason' => str_repeat('á', 2001)]);

        // Máximos en caracteres (acentos y emoji) contra columnas reales
        $ok = $this->fullConsultation();
        $results['vacuna nombre 100 emoji'] = $send($ok, ['vaccines.0.vaccine_name' => str_repeat('💉', 100)]);
        $results['vacuna nombre 101'] = $send($ok->refresh(), ['vaccines.0.vaccine_name' => str_repeat('á', 101)]);
        $results['dosis vacuna 50 á'] = $send($ok->refresh(), ['vaccines.0.dose_type' => str_repeat('á', 50)]);
        $results['cirujano 191 ñ'] = $send($ok->refresh(), ['surgical_note.surgeon' => str_repeat('ñ', 191)]);
        $results['dx preop 255 emoji'] = $send($ok->refresh(), ['surgical_note.diagnosis_pre_op' => str_repeat('🙂', 255)]);
        $results['receta dosis 500 á'] = $send($ok->refresh(), ['prescriptions.0.dosage' => str_repeat('á', 500)]);
        $results['receta vía 500 á'] = $send($ok->refresh(), ['prescriptions.0.route' => str_repeat('á', 500)]);
        $results['receta notas 32768 á (65536 bytes)'] = $send($ok->refresh(), ['prescriptions.0.notes' => str_repeat('á', 32768)]);
        $results['receta notas 32767 á (65534 bytes)'] = $send($ok->refresh(), ['prescriptions.0.notes' => str_repeat('á', 32767)]);
        $results['orden notas 16384 emoji (65536 bytes)'] = $send($ok->refresh(), ['medical_order.notes' => str_repeat('😀', 16384)]);
        $results['dx code 20'] = $send($ok->refresh(), ['diagnoses.0.code' => str_repeat('A', 20)]);
        $results['orden tipo laboratorio minúsculas'] = $send($ok->refresh(), ['medical_order.type' => 'laboratorio']);
        $results['fecha vacía'] = $send($ok->refresh(), ['consulted_at' => '']);
        $results['plan 70000 bytes (longtext)'] = $send($ok->refresh(), ['plan' => str_repeat('á', 35000)]);
        $results['motivo TEXT 2000 emoji'] = $send($ok->refresh(), ['reason' => str_repeat('😀', 2000)]);
        $this->log('validación', $results);
        $this->assertTrue(true);
    }

    // ───────────────────────── 5. Fecha ─────────────────────────

    public function test_fecha_en_edicion(): void
    {
        $r = [];
        $case = function (string $label, callable $mut) use (&$r) {
            $c = $this->fullConsultation();
            $p = $this->headEditPayload($this->editProps($c));
            $mut($p);
            $res = $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), $p);
            $r[$label] = [$res->getStatusCode(), DB::table('consultations')->where('id', $c->id)->value('consulted_at')];
        };
        $case('sin tocar (minuto, sin segundos)', fn (&$p) => null);
        $case('mismo minuto con otros segundos', function (&$p) { $p['consulted_at'] = '2026-11-20 10:30:12'; });
        $case('mismo minuto en ISO con Z', function (&$p) { $p['consulted_at'] = '2026-11-20T10:30:00.000Z'; });
        $case('otra hora', function (&$p) { $p['consulted_at'] = '2026-11-20T11:05'; });
        $case('otra hora en ISO con offset -06:00', function (&$p) { $p['consulted_at'] = '2026-11-20T11:05:00-06:00'; });
        $case('sin mandarla', function (&$p) { unset($p['consulted_at']); });
        $case('vacía', function (&$p) { $p['consulted_at'] = ''; });
        $this->log('fecha', $r);
        $this->assertTrue(true);
    }

    // ───────────────────────── 6. Versiones ─────────────────────────

    public function test_versiones_por_camino(): void
    {
        $r = [];
        // Edición normal
        $c = $this->fullConsultation();
        $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), $this->headEditPayload($this->editProps($c)))->assertRedirect();
        $r['edicion'] = [ConsultationVersion::where('consultation_id', $c->id)->count(), DB::table('audit_logs')->where('entity_id', $c->id)->where('action', 'consultation.updated')->count()];

        // Diálogo corto
        $c = $this->fullConsultation();
        $this->actingAs($this->doctor)->putJson(route('v2.patients.consultations.update', [$this->patient, $c]), $this->dialogPayload($c));
        $r['dialogo_corto'] = [ConsultationVersion::where('consultation_id', $c->id)->count(), DB::table('audit_logs')->where('entity_id', $c->id)->where('action', 'consultation.updated')->count()];

        // Residente: agregar estudios y recetas
        $c = $this->fullConsultation();
        $this->actingAs($this->doctor)->postJson(route('v2.residente.study-order.confirm'), [
            'patient_id' => $this->patient->id, 'consultation_id' => $c->id,
            'study_orders' => [['study_name' => 'Carga viral virus hepatitis C'], ['study_name' => 'Nivel sérico de tacrolimus', 'type' => 'otro'], ['study_name' => 'Rx de tórax', 'type' => 'imagen']],
        ])->assertOk();
        $this->actingAs($this->doctor)->postJson(route('v2.residente.prescription.confirm'), [
            'patient_id' => $this->patient->id, 'consultation_id' => $c->id,
            'prescriptions' => [['medication' => 'Metformina 850 mg', 'dosage' => '1', 'frequency' => 'c/12h', 'duration' => '30 d']],
        ])->assertOk();
        $r['residente_agrega_2_veces'] = [ConsultationVersion::where('consultation_id', $c->id)->count(), DB::table('audit_logs')->where('entity_id', $c->id)->where('action', 'consultation.updated')->count()];
        $r['residente_tipos_estudio'] = DB::table('consultation_study_orders')->where('consultation_id', $c->id)->orderBy('id')->pluck('type', 'study_name');

        // Residente: consulta nueva
        $cid = $this->actingAs($this->doctor)->postJson(route('v2.residente.consultation.confirm'), [
            'patient_id' => $this->patient->id, 'reason' => 'Control ficticio',
            'diagnoses' => [['code_system' => 'icd11', 'code' => 'BA00', 'description' => 'Hipertensión esencial', 'is_primary' => true]],
            'prescriptions' => [['medication' => 'Losartán 50 mg', 'dosage' => '1', 'frequency' => 'c/24h', 'duration' => '30 d']],
            'study_orders' => [['study_name' => 'Perfil de lípidos', 'type' => 'laboratorio']],
        ])->assertOk()->json('consultation_id');
        $r['residente_nueva'] = [
            'versiones' => ConsultationVersion::where('consultation_id', $cid)->count(),
            'dx' => DB::table('consultation_diagnoses')->where('consultation_id', $cid)->get(['code_system', 'code', 'is_primary']),
            'recetas' => DB::table('consultation_prescriptions')->where('consultation_id', $cid)->count(),
            'estudios' => DB::table('consultation_study_orders')->where('consultation_id', $cid)->get(['study_name', 'type']),
            'bitacora_created' => DB::table('audit_logs')->where('entity_id', $cid)->where('action', 'consultation.created')->count(),
            'consulted_at' => DB::table('consultations')->where('id', $cid)->value('consulted_at'),
        ];

        // Dictado sobre consulta existente, por el camino completo (sesión dentro de transacción)
        $c = $this->fullConsultation('-3 days');
        $before = $this->snap($c->id);
        $this->actingAs($this->doctor);
        app(SaveVoiceDictationSessionAction::class)($c->id, [
            'session_id' => 'rev-'.uniqid(), 'audio_gcs_uri' => 'gs://ficticio/a.wav', 'transcription' => 'texto ficticio',
            'ai_metadata' => ['provider' => 'x', 'model' => 'y', 'tokens_used' => 1, 'latency_ms' => 1],
            'structured_documents' => [
                'soap_note' => ['plan' => 'No debe pisar'],
                'diagnoses' => [['description' => 'Cefalea tensional', 'cie10_code' => 'G44.2']],
                'patient_indications' => 'Reposo',
            ],
        ], $this->doctor->id);
        $r['dictado'] = [
            'versiones' => ConsultationVersion::where('consultation_id', $c->id)->count(),
            'version_autor' => ConsultationVersion::where('consultation_id', $c->id)->value('edited_by_user_id') === $this->doctor->id,
            'bitacora' => DB::table('audit_logs')->where('entity_id', $c->id)->where('action', 'consultation.updated')->get(['actor_user_id', 'context']),
            'cambios' => $this->diff($before, $this->snap($c->id)),
        ];

        // Duplicar receta
        $c = $this->fullConsultation('-2 days');
        $nid = $this->actingAs($this->doctor)->postJson(route('v2.consultations.duplicate-prescription', $c))->assertOk()->json('consultation_id');
        $r['duplicar'] = [
            'grupos' => DB::table('consultation_prescriptions')->where('consultation_id', $nid)->pluck('controlled_group'),
            'versiones_origen' => ConsultationVersion::where('consultation_id', $c->id)->count(),
            'bitacora_created' => DB::table('audit_logs')->where('entity_id', $nid)->where('action', 'consultation.created')->count(),
        ];

        $this->log('versiones', $r);
        $this->assertTrue(true);
    }

    public function test_falla_a_la_mitad_revierte_version_y_cambios(): void
    {
        $c = $this->fullConsultation();
        $before = $this->snap($c->id);
        $this->actingAs($this->doctor);
        $dto = new ConsultationDTO(
            organizationId: $this->org->id, patientId: $this->patient->id, createdByUserId: $this->doctor->id,
            doctorId: null, serviceId: null, consultedAt: null, visitKind: null, clinicOrHospital: null, consultCharge: null,
            pulse: null, bpSystolic: null, bpDiastolic: null, respiratoryRate: null, temperatureC: null, oxygenSaturation: null,
            glucoseMgDl: null, weightKg: null, heightM: null, bmi: null,
            reason: null, subjective: null, objective: null, assessment: null, plan: 'PLAN QUE NO DEBE QUEDAR', extraNotes: null,
            reviewOfSystems: null, physicalExam: null, specialtyCode: null, specialtyData: null, specialtyVisualData: null, medicalNotes: null,
            vaccines: [['vaccine_name' => 'X', 'dose_type' => str_repeat('d', 60)]], // dosis de 60 en varchar(50): truena a la mitad
        );
        $err = null;
        try {
            app(UpdateConsultationAction::class)->execute($c, $dto);
        } catch (\Throwable $e) {
            $err = class_basename($e);
        }
        $this->log('falla a la mitad', ['error' => $err, 'versiones' => ConsultationVersion::where('consultation_id', $c->id)->count(), 'diff' => $this->diff($before, $this->snap($c->id))]);
        $this->assertNotNull($err);
        $this->assertSame(0, ConsultationVersion::where('consultation_id', $c->id)->count());
        $this->assertSame([], $this->diff($before, $this->snap($c->id)));
    }

    // ───────────────────────── Altas ─────────────────────────

    public function test_altas_por_pantalla_completa_y_agenda(): void
    {
        $cat = MedicalCatalog::create(['code' => 'J06.9', 'description' => 'Infección aguda de vías respiratorias superiores', 'type' => 'CIE10']);
        $body = [
            'consulted_at' => '2026-11-28T09:15', 'reason' => 'Alta ficticia', 'plan' => 'Plan alta',
            'pulse' => 0, 'glucose_mg_dl' => 0, 'consult_charge' => 0, 'temperature_c' => 36.6,
            'diagnoses' => [['id' => $cat->id, 'code' => 'J06.9', 'description' => 'Infección aguda de vías respiratorias superiores', 'type' => 'CIE10'], ['id' => null, 'code' => '', 'description' => 'Dx personal', 'type' => 'PERSONAL']],
            'prescriptions' => [['medication' => 'Clonazepam 2 mg', 'dosage' => '1', 'controlled_group' => 'II']],
            'medical_order' => ['type' => 'Gabinete', 'content' => '<p>Rx</p>', 'notes' => ''],
            'vaccines' => [['vaccine_name' => 'Influenza', 'dose_type' => '1ra Dosis', 'application_date' => '2026-11-28']],
            'surgical_note' => ['surgeon' => '', 'anesthesiologist' => '', 'assistants' => '', 'diagnosis_pre_op' => '', 'diagnosis_post_op' => '', 'surgery_time' => null, 'findings' => '', 'procedure_description' => ''],
            'specialty_code' => 'gyn', 'specialty_data' => ['gyn' => ['regular' => true, 'ciclos' => 0]],
        ];
        $r = [];
        $res = $this->actingAs($this->doctor)->postJson(route('v2.consultations.store'), $body + ['patient_id' => $this->patient->id]);
        $id1 = Consultation::where('reason', 'Alta ficticia')->latest('id')->value('id');
        $r['pantalla_completa'] = ['status' => $res->getStatusCode(), 'snap' => $this->snap((int) $id1)];
        $res = $this->actingAs($this->doctor)->post(route('v2.patients.consultations.store', $this->patient), $body); // FormData
        $id2 = Consultation::where('reason', 'Alta ficticia')->latest('id')->value('id');
        $r['agenda'] = ['status' => $res->getStatusCode(), 'snap' => $this->snap((int) $id2), 'bitacora_created' => DB::table('audit_logs')->where('entity_id', $id2)->where('action', 'consultation.created')->count()];
        $res = $this->actingAs($this->doctor)->post(route('v2.patients.consultations.store', $this->patient), ['reason' => 'Sin fecha']);
        $r['agenda_sin_fecha'] = DB::table('consultations')->where('reason', 'Sin fecha')->value('consulted_at');
        $this->log('altas', $r);
        $this->assertNotSame($id1, $id2);
    }
}
