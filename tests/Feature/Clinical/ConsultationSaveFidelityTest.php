<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Actions\ApplyVoiceDictationToConsultationAction;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationOrder;
use App\Models\ConsultationPrescription;
use App\Models\ConsultationStudyOrder;
use App\Models\ConsultationSurgicalNote;
use App\Models\ConsultationVaccine;
use App\Models\ConsultationVersion;
use App\Models\Doctor;
use App\Models\MedicalCatalog;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Guardado fiel de consultas (auditoría 2026-11-28, `verificacion/guardado-consultas.md`).
 * Cada prueba reproduce un defecto D-xx que fallaba en a87eccb2. Todos los datos son ficticios.
 */
class ConsultationSaveFidelityTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
        Role::findOrCreate('Médico', 'web');
        foreach (['editar consulta', 'ver consultas'] as $permiso) {
            Permission::findOrCreate($permiso, 'web');
            Role::findByName('Médico', 'web')->givePermissionTo($permiso);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org Prueba', 'slug' => 'org-prueba', 'status' => 'active']);
        $this->doctor = $this->makeDoctor();
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function makeDoctor(bool $withDoctorRecord = false): User
    {
        $u = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $u->assignRole('Médico');
        $u->organizations()->attach($this->org->id);

        if ($withDoctorRecord) {
            Doctor::create(['organization_id' => $this->org->id, 'user_id' => $u->id, 'first_name' => 'Médica', 'paternal_last_name' => 'Ficticia']);
        }

        return $u;
    }

    private function consultation(string $age, array $attrs = []): Consultation
    {
        $c = Consultation::factory()->create($attrs + [
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id, 'plan' => 'PLAN ORIGINAL',
        ]);
        DB::table('consultations')->where('id', $c->id)->update(['created_at' => now()->modify($age)]);

        return $c->refresh();
    }

    private function update(Consultation $c, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->doctor)->put(route('v2.consultations.update', $c), $extra + [
            'patient_id' => $c->patient_id,
            'consulted_at' => $c->consulted_at?->format('Y-m-d H:i:s'),
            'plan' => 'PLAN CORREGIDO',
        ]);
    }

    private function store(array $data)
    {
        return $this->actingAs($this->doctor)->from(route('v2.consultations.create'))
            ->post(route('v2.consultations.store'), $data + [
                'patient_id' => $this->patient->id,
                'consulted_at' => '2026-11-28 10:00:00',
                'reason' => 'Consulta de prueba',
            ]);
    }

    /** Lo que manda `Pages/V2/Consultations/Edit.vue` al guardar sin tocar nada (mismo mapeo que su useForm). */
    private function editPayload(Consultation $c): array
    {
        $c = Consultation::query()->with(['diagnoses.medicalCatalog', 'prescriptions', 'orders', 'vaccines', 'surgicalNote'])->findOrFail($c->id);
        $js = json_decode($c->toJson(), true); // tal cual lo recibe el navegador
        $or = fn ($v, $fallback) => ($v === null || $v === '' || $v === false || $v === 0) ? $fallback : $v; // `a || b` de JavaScript
        $first = $js['orders'][0] ?? null;
        $sn = $js['surgical_note'] ?? null;
        $m = [];
        preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/', (string) $js['consulted_at'], $m);

        $payload = [
            'edit_reason' => '',
            'medical_order_id' => $first['id'] ?? null,
            'patient_id' => $js['patient_id'],
            'doctor_id' => $js['doctor_id'],
            'consulted_at' => $m ? "{$m[1]}T{$m[2]}" : $js['consulted_at'],
            'visit_kind' => $or($js['visit_kind'], ''),
            'clinic_or_hospital' => $or($js['clinic_or_hospital'], ''),
            'consult_charge' => $or($js['consult_charge'], null),
        ];
        foreach (['pulse', 'bp_systolic', 'bp_diastolic', 'respiratory_rate', 'temperature_c', 'oxygen_saturation', 'glucose_mg_dl', 'weight_kg', 'height_m', 'bmi'] as $k) {
            $payload[$k] = $js[$k] ?? null;
        }
        foreach (['reason', 'subjective', 'objective', 'assessment', 'plan', 'extra_notes', 'review_of_systems', 'physical_exam', 'medical_notes', 'external_pacs_link'] as $k) {
            $payload[$k] = $or($js[$k] ?? null, '');
        }
        $payload['photos'] = [];
        $diagnoses = $js['diagnoses'];
        usort($diagnoses, fn ($a, $b) => (int) (bool) $b['is_primary'] <=> (int) (bool) $a['is_primary']); // el principal primero
        $payload['diagnoses'] = array_map(fn ($d) => [
            'id' => $d['medical_catalog_id'],
            'code' => $d['code'],
            'description' => $d['description'],
            'type' => ['icd10' => 'CIE10', 'icd11' => 'CIE11', 'custom' => 'PERSONAL'][$d['code_system']] ?? 'PERSONAL',
            'notes' => $or($d['notes'], null),
        ], $diagnoses);
        $payload['prescriptions'] = array_map(fn ($p) => [
            'medication' => $p['medication'],
            'medication_id' => $p['medication_id'],
            'dosage' => $or($p['dosage'], ''),
            'frequency' => $or($p['frequency'], ''),
            'duration' => $or($p['duration'], ''),
            'notes' => $or($p['notes'], ''),
            'route' => $or($p['route'], null),
            'presentation' => $or($p['presentation'], null),
            'controlled_group' => $or($p['controlled_group'], null),
        ], $js['prescriptions']);
        $payload['medical_order'] = [
            'type' => $or($first['type'] ?? null, 'Laboratorio'),
            'content' => $or($first['content'] ?? null, ''),
            'notes' => $or($first['notes'] ?? null, ''),
        ];
        $payload['vaccines'] = array_map(fn ($v) => [
            'vaccine_name' => $v['vaccine_name'],
            'dose_type' => $or($v['dose_type'], null),
            'application_date' => $or($v['application_date'], null),
            'notes' => $or($v['notes'], null),
            'lot_number' => $or($v['lot_number'], null),
            'expiry_date' => $or($v['expiry_date'], null),
            'manufacturer' => $or($v['manufacturer'], null),
            'vaccine_code' => $or($v['vaccine_code'], null),
        ], $js['vaccines']);
        $payload['surgical_note'] = [
            'surgeon' => $or($sn['surgeon'] ?? null, ''),
            'anesthesiologist' => $or($sn['anesthesiologist'] ?? null, ''),
            'assistants' => $or($sn['assistants'] ?? null, ''),
            'diagnosis_pre_op' => $or($sn['diagnosis_pre_op'] ?? null, ''),
            'diagnosis_post_op' => $or($sn['diagnosis_post_op'] ?? null, ''),
            'surgery_time' => $sn['surgery_time'] ?? null,
            'findings' => $or($sn['findings'] ?? null, ''),
            'procedure_description' => $or($sn['procedure_description'] ?? null, ''),
        ];
        $payload['specialty_code'] = $or($js['specialty_code'], null);
        $payload['specialty_data'] = $or($js['specialty_data'], null);
        $payload['specialty_visual_data'] = $or($js['specialty_visual_data'], null);

        return $payload;
    }

    /** Estado clínico comparable (sin ids ni marcas de tiempo, que cambian al recrear hijos). */
    private function clinicalState(Consultation $c): array
    {
        $rows = fn (string $table, array $cols, string $orderBy) => DB::table($table)
            ->where('consultation_id', $c->id)->whereNull('deleted_at')->orderBy($orderBy)->get($cols)
            ->map(fn ($r) => (array) $r)->all();
        $raw = (array) DB::table('consultations')->where('id', $c->id)->first();
        $consultation = array_intersect_key($raw, array_flip([
            'doctor_id', 'service_id', 'consulted_at', 'visit_kind', 'clinic_or_hospital', 'consult_charge', 'pulse',
            'bp_systolic', 'bp_diastolic', 'respiratory_rate', 'temperature_c', 'oxygen_saturation', 'glucose_mg_dl',
            'weight_kg', 'height_m', 'bmi', 'reason', 'subjective', 'objective', 'assessment', 'plan', 'extra_notes',
            'review_of_systems', 'physical_exam', 'specialty_code',
        ]));
        $consultation['specialty_data'] = json_decode((string) $raw['specialty_data'], true);

        return [
            'consultation' => $consultation,
            'patient_notes' => DB::table('patients')->where('id', $c->patient_id)->value('medical_notes'),
            'diagnoses' => $rows('consultation_diagnoses', ['code_system', 'code', 'description', 'is_primary', 'notes', 'medical_catalog_id'], 'description'),
            'prescriptions' => $rows('consultation_prescriptions', ['medication', 'medication_id', 'dosage', 'frequency', 'duration', 'notes', 'route', 'presentation', 'controlled_group'], 'medication'),
            'orders' => $rows('consultation_orders', ['type', 'content', 'notes'], 'content'),
            'vaccines' => $rows('consultation_vaccines', ['vaccine_name', 'dose_type', 'application_date', 'notes', 'lot_number', 'expiry_date', 'manufacturer', 'vaccine_code'], 'vaccine_name'),
            'surgical' => $rows('consultation_surgical_notes', ['surgeon', 'anesthesiologist', 'assistants', 'diagnosis_pre_op', 'diagnosis_post_op', 'surgery_time', 'findings', 'procedure_description'], 'surgeon'),
            'study_orders' => $rows('consultation_study_orders', ['study_name', 'instructions', 'type'], 'study_name'),
        ];
    }

    /** Consulta completa, con forma de importada: segundos en la fecha, Dx principal en segundo lugar, varias órdenes. */
    private function fullConsultation(): Consultation
    {
        $titular = Doctor::create(['organization_id' => $this->org->id, 'first_name' => 'Titular', 'paternal_last_name' => 'Ficticio']);
        $c = $this->consultation('-1 hours', [
            'doctor_id' => $titular->id, 'consulted_at' => '2026-11-20 10:30:45', 'clinic_or_hospital' => 'Clínica Ficticia',
            'consult_charge' => 450, 'pulse' => 72, 'bp_systolic' => 120, 'bp_diastolic' => 80, 'respiratory_rate' => 16,
            'temperature_c' => 36.5, 'oxygen_saturation' => 97, 'glucose_mg_dl' => 98, 'weight_kg' => 70.5, 'height_m' => 1.7,
            'bmi' => 24.4, 'reason' => 'Control', 'extra_notes' => 'Notas adicionales', 'review_of_systems' => 'Sin datos',
            'physical_exam' => 'Normal', 'specialty_code' => 'gyn', 'specialty_data' => ['ago' => ['g' => 1]],
        ]);
        $catalog = MedicalCatalog::create(['type' => 'CIE10', 'code' => 'J06.9', 'description' => 'Infección aguda de las vías respiratorias superiores, no especificada']);
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => 'J06.9', 'description' => 'Texto que trajo el sistema anterior', 'is_primary' => false, 'medical_catalog_id' => $catalog->id]);
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'custom', 'code' => 'P-901', 'description' => 'Diagnóstico personal principal', 'is_primary' => true, 'notes' => 'Nota del Dx']);
        ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Clonazepam 2 mg', 'dosage' => rtrim(str_repeat('Media tableta por la noche. ', 12)), 'frequency' => 'Cada 24 h', 'duration' => '30 días', 'route' => 'Oral', 'controlled_group' => 'III']);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>']);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Gabinete', 'content' => '<p>Radiografía de tórax</p>']);
        ConsultationVaccine::create(['consultation_id' => $c->id, 'vaccine_name' => 'Influenza', 'dose_type' => 'Única', 'application_date' => '2026-11-20', 'lot_number' => 'L-123', 'expiry_date' => '2027-05-31', 'manufacturer' => 'Fabricante X', 'vaccine_code' => 'FLU']);
        ConsultationSurgicalNote::create(['consultation_id' => $c->id, 'surgeon' => 'Cirujano Ficticio', 'anesthesiologist' => 'Anestesióloga Ficticia', 'diagnosis_pre_op' => 'Dx pre', 'surgery_time' => 45, 'findings' => 'Hallazgos', 'procedure_description' => 'Descripción']);
        ConsultationStudyOrder::create(['consultation_id' => $c->id, 'study_name' => 'Hemoglobina glucosilada', 'type' => 'Laboratorio']);

        return $c->refresh();
    }

    // ── D-01 ────────────────────────────────────────────────────────────────

    public function test_d01_residente_no_duplica_hijos_al_confirmar_consulta(): void
    {
        $cid = $this->actingAs($this->doctor)->postJson(route('v2.residente.consultation.confirm'), [
            'patient_id' => $this->patient->id,
            'reason' => 'Control sintético',
            'diagnoses' => [['code_system' => 'icd10', 'code' => 'E11.9', 'description' => 'Diabetes mellitus tipo 2 sin complicaciones', 'is_primary' => true]],
            'prescriptions' => [['medication' => 'Metformina 850 mg', 'dosage' => '1 tableta', 'frequency' => 'cada 12 h', 'duration' => '30 días']],
            'study_orders' => [['study_name' => 'Hemoglobina glucosilada', 'type' => 'Laboratorio']],
            'vaccines' => [['vaccine_name' => 'Influenza', 'dose_type' => 'Única']],
        ])->assertOk()->json('consultation_id');

        $this->assertSame(1, DB::table('consultation_diagnoses')->where('consultation_id', $cid)->count());
        $this->assertSame(1, DB::table('consultation_prescriptions')->where('consultation_id', $cid)->count());
        $this->assertSame(1, DB::table('consultation_study_orders')->where('consultation_id', $cid)->count());
        $this->assertSame(1, DB::table('consultation_vaccines')->where('consultation_id', $cid)->count());
    }

    // ── D-02 / D-19 ─────────────────────────────────────────────────────────

    public function test_d02_editar_una_orden_conserva_las_demas(): void
    {
        $c = $this->consultation('-1 hours');
        $primera = ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>']);
        $segunda = ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Gabinete', 'content' => '<p>Radiografía de tórax</p>']);

        $this->update($c, [
            'medical_order_id' => $primera->id,
            'medical_order' => ['type' => 'Laboratorio', 'content' => '<p>Biometría hemática completa</p>', 'notes' => ''],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, ConsultationOrder::where('consultation_id', $c->id)->count());
        $this->assertSame('<p>Radiografía de tórax</p>', ConsultationOrder::find($segunda->id)?->content);
        $this->assertSame('<p>Biometría hemática completa</p>', ConsultationOrder::find($primera->id)?->content);
    }

    public function test_d02_pantalla_vieja_sin_id_de_orden_corrige_la_primera_y_conserva_las_demas(): void
    {
        $c = $this->consultation('-1 hours');
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>']);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Gabinete', 'content' => '<p>Radiografía de tórax</p>']);

        $this->update($c, ['medical_order' => ['type' => 'Laboratorio', 'content' => '<p>Química sanguínea</p>', 'notes' => '']])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['<p>Química sanguínea</p>', '<p>Radiografía de tórax</p>'],
            ConsultationOrder::where('consultation_id', $c->id)->pluck('content')->all(),
        );
    }

    public function test_d02_orden_nueva_en_consulta_con_ordenes_no_pisa_las_existentes(): void
    {
        $c = $this->consultation('-1 hours');
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>']);

        // La pantalla manda medical_order_id vacío cuando la orden del editor es nueva.
        $this->update($c, ['medical_order_id' => '', 'medical_order' => ['type' => 'Gabinete', 'content' => '<p>Ultrasonido</p>', 'notes' => '']])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, ConsultationOrder::where('consultation_id', $c->id)->count());
    }

    public function test_d02_no_se_puede_tocar_la_orden_de_otra_consulta(): void
    {
        $c = $this->consultation('-1 hours');
        $otra = $this->consultation('-1 hours');
        $ajena = ConsultationOrder::create(['consultation_id' => $otra->id, 'type' => 'Laboratorio', 'content' => '<p>Orden de otra consulta</p>']);

        $this->update($c, ['medical_order_id' => $ajena->id, 'medical_order' => ['type' => 'Laboratorio', 'content' => '<p>Intento</p>', 'notes' => '']])
            ->assertRedirect();

        $this->assertSame('<p>Orden de otra consulta</p>', ConsultationOrder::find($ajena->id)?->content);
    }

    public function test_d19_orden_vaciada_en_el_editor_no_queda_en_blanco(): void
    {
        $c = $this->consultation('-1 hours');
        $orden = ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>']);

        $this->update($c, ['medical_order_id' => $orden->id, 'medical_order' => ['type' => 'Laboratorio', 'content' => '<p><br></p>', 'notes' => '']])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, ConsultationOrder::where('consultation_id', $c->id)->count());
    }

    public function test_n3_lista_de_ordenes_al_editar_se_rechaza_y_no_duplica(): void
    {
        // N3 (revisión 2026-11-28): una lista no dice a qué orden guardada corresponde cada elemento y las duplicaba.
        $c = $this->consultation('-1 hours');
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>']);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Gabinete', 'content' => '<p>Radiografía de tórax</p>']);

        $this->update($c, ['medical_order' => [
            ['type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>', 'notes' => ''],
            ['type' => 'Gabinete', 'content' => '<p>Radiografía de tórax</p>', 'notes' => ''],
        ]])->assertSessionHasErrors('medical_order');

        $this->assertSame(2, ConsultationOrder::where('consultation_id', $c->id)->count());
        $this->assertSame('PLAN ORIGINAL', $c->refresh()->plan, 'Rechazada, no se guarda nada');
    }

    public function test_d19_alta_con_editor_de_orden_vacio_no_crea_orden(): void
    {
        $this->store(['medical_order' => ['type' => 'Laboratorio', 'content' => '<p><br></p>', 'notes' => '']])->assertSessionHasNoErrors();

        $id = Consultation::where('patient_id', $this->patient->id)->value('id');
        $this->assertSame(0, ConsultationOrder::where('consultation_id', $id)->count());
    }

    // ── D-06 ────────────────────────────────────────────────────────────────

    public function test_trampa_editar_con_paciente_medico_y_cita_no_lo_rechazan_las_reglas_de_alta(): void
    {
        // Integración con acceso-urgente: las reglas de edición de patient_id, doctor_id y appointment_id reemplazan a
        // las de alta (array_merge). Con `+` quedaban las de alta, sin usuario, y toda edición se rechazaba.
        $titular = Doctor::create(['organization_id' => $this->org->id, 'first_name' => 'Titular', 'paternal_last_name' => 'Ficticio']);
        $c = $this->consultation('-1 hours', ['doctor_id' => $titular->id]);

        $this->update($c, ['patient_id' => $this->patient->id, 'doctor_id' => $titular->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('PLAN CORREGIDO', $c->refresh()->plan);
    }

    public function test_specialty_data_conserva_los_textos_vacios_al_editar(): void
    {
        // ConvertEmptyStringsToNull volvía null un texto vacío dentro del JSON de la especialidad.
        $data = ['gyn' => ['fum' => '2026-10-01', 'regular' => true, 'ciclos' => 0, 'nota' => '']];
        $c = $this->consultation('-1 hours', ['specialty_code' => 'gyn', 'specialty_data' => $data]);

        $this->actingAs($this->doctor)->putJson(route('v2.consultations.update', $c), [
            'consulted_at' => $c->consulted_at->format('Y-m-d H:i:s'), 'plan' => 'PLAN CORREGIDO',
            'specialty_code' => 'gyn', 'specialty_data' => $data,
        ])->assertRedirect();

        $this->assertSame($data, $c->refresh()->specialty_data);
        $this->assertSame('PLAN CORREGIDO', $c->plan);
    }

    public function test_d06_vaciar_campos_al_editar_los_deja_vacios(): void
    {
        $c = $this->consultation('-1 hours', [
            'weight_kg' => 80, 'pulse' => 70, 'clinic_or_hospital' => 'Clínica', 'consult_charge' => 500,
            'extra_notes' => 'Notas', 'specialty_code' => 'gyn', 'specialty_data' => ['x' => 1],
        ]);

        $this->update($c, [
            'plan' => '', 'weight_kg' => '', 'pulse' => '', 'clinic_or_hospital' => '', 'consult_charge' => '',
            'extra_notes' => '', 'specialty_code' => '', 'specialty_data' => null,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $c->refresh();
        $this->assertNull($c->plan);
        $this->assertNull($c->weight_kg);
        $this->assertNull($c->pulse);
        $this->assertNull($c->clinic_or_hospital);
        $this->assertNull($c->consult_charge);
        $this->assertNull($c->extra_notes);
        $this->assertNull($c->specialty_code);
        $this->assertNull($c->specialty_data);
    }

    public function test_n4_medico_en_blanco_al_editar_conserva_al_titular(): void
    {
        // N4 (revisión 2026-11-28): en blanco es «sin cambio», nunca «quitar al titular» ni «poner a quien edita».
        $editor = $this->makeDoctor(withDoctorRecord: true);
        $titular = Doctor::create(['organization_id' => $this->org->id, 'first_name' => 'Titular', 'paternal_last_name' => 'Ficticio']);
        $c = $this->consultation('-1 hours', ['doctor_id' => $titular->id, 'created_by_user_id' => $editor->id]);
        $this->patient->doctors()->attach($editor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $this->update($c, ['doctor_id' => ''], $editor)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($titular->id, (int) $c->refresh()->doctor_id, 'Pantalla de edición');

        // Diálogo corto de la lista del paciente, con el médico en null.
        $this->actingAs($editor)->put(route('v2.patients.consultations.update', [$this->patient, $c]), [
            'doctor_id' => null, 'consulted_at' => $c->consulted_at->format('Y-m-d H:i'), 'visit_kind' => $c->visit_kind, 'plan' => 'P',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($titular->id, (int) $c->refresh()->doctor_id, 'Diálogo corto');
    }

    public function test_n4_consulta_sin_medico_no_toma_el_de_quien_edita(): void
    {
        $editor = $this->makeDoctor(withDoctorRecord: true);
        $c = $this->consultation('-1 hours', ['doctor_id' => null, 'created_by_user_id' => $editor->id]);
        $this->patient->doctors()->attach($editor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $this->update($c, ['doctor_id' => ''], $editor)->assertSessionHasNoErrors();
        $this->update($c->refresh(), [], $editor)->assertSessionHasNoErrors();

        $this->assertNull($c->refresh()->doctor_id);
    }

    public function test_d06_editar_sin_mandar_medico_no_lo_cambia(): void
    {
        $editor = $this->makeDoctor(withDoctorRecord: true);
        $titular = Doctor::create(['organization_id' => $this->org->id, 'first_name' => 'Titular', 'paternal_last_name' => 'Ficticio']);
        $c = $this->consultation('-1 hours', ['doctor_id' => $titular->id, 'created_by_user_id' => $editor->id]);
        $this->patient->doctors()->attach($editor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $this->update($c, [], $editor)->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($titular->id, (int) $c->refresh()->doctor_id);
    }

    public function test_d06_caminos_parciales_no_borran_lo_que_no_mandan(): void
    {
        $c = $this->consultation('-1 hours', ['extra_notes' => 'Indicaciones', 'review_of_systems' => 'RPS', 'weight_kg' => 61]);
        DB::table('patients')->where('id', $this->patient->id)->update(['medical_notes' => 'Nota fija del paciente']);

        // Editor rápido de la lista del paciente: manda solo sus diez campos.
        $this->actingAs($this->doctor)->put(route('v2.patients.consultations.update', [$this->patient, $c]), [
            'doctor_id' => null, 'consulted_at' => $c->consulted_at->format('Y-m-d H:i'), 'visit_kind' => $c->visit_kind,
            'clinic_or_hospital' => '', 'consult_charge' => null, 'reason' => 'Motivo', 'subjective' => 'S', 'objective' => 'O',
            'assessment' => 'A', 'plan' => 'P',
        ])->assertRedirect()->assertSessionHasNoErrors();
        // Pantalla de edición: siempre manda medical_notes vacío (no es columna de la consulta).
        $this->update($c->refresh(), ['medical_notes' => ''])->assertSessionHasNoErrors();

        $c->refresh();
        $this->assertSame('Indicaciones', $c->extra_notes);
        $this->assertSame('RPS', $c->review_of_systems);
        $this->assertEquals(61, (float) $c->weight_kg);
        $this->assertSame('Nota fija del paciente', DB::table('patients')->where('id', $this->patient->id)->value('medical_notes'));
    }

    // ── D-07 ────────────────────────────────────────────────────────────────

    public function test_d07_fecha_vacia_al_editar_se_rechaza_y_no_mueve_la_consulta(): void
    {
        $c = $this->consultation('-1 hours', ['consulted_at' => '2026-11-20 10:30:00']);

        $this->update($c, ['consulted_at' => ''])->assertSessionHasErrors('consulted_at');

        $this->assertSame('2026-11-20 10:30:00', $c->refresh()->consulted_at->format('Y-m-d H:i:s'));
    }

    public function test_d07_editar_sin_mandar_fecha_no_la_cambia(): void
    {
        $c = $this->consultation('-1 hours', ['consulted_at' => '2026-11-20 10:30:00']);

        $this->actingAs($this->doctor)->put(route('v2.consultations.update', $c), ['plan' => 'PLAN CORREGIDO'])
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-11-20 10:30:00', $c->refresh()->consulted_at->format('Y-m-d H:i:s'));
    }

    public function test_d07_editar_sin_tocar_la_fecha_conserva_los_segundos(): void
    {
        $c = $this->consultation('-1 hours', ['consulted_at' => '2026-11-20 10:30:45']);

        $this->update($c, ['consulted_at' => '2026-11-20T10:30'])->assertSessionHasNoErrors();

        $this->assertSame('2026-11-20 10:30:45', $c->refresh()->consulted_at->format('Y-m-d H:i:s'));
    }

    public function test_d07_alta_sin_fecha_usa_la_hora_del_consultorio(): void
    {
        $this->actingAs($this->doctor)->post(route('v2.consultations.store'), [
            'patient_id' => $this->patient->id, 'reason' => 'Sin fecha',
        ])->assertSessionHasNoErrors();

        $stored = DB::table('consultations')->where('reason', 'Sin fecha')->value('consulted_at');
        $wall = Carbon::now(orgTimezone())->format('Y-m-d H:i:s');
        $this->assertLessThan(180, abs(strtotime((string) $stored) - strtotime($wall)), "Guardó {$stored}; hora del consultorio {$wall}");
    }

    // ── D-03 ────────────────────────────────────────────────────────────────

    public function test_d03_editar_consulta_importada_acepta_su_propio_codigo_de_especialidad(): void
    {
        foreach (['GINECO_IMPORTADA', 'OBSTET_IMPORTADA', 'general', 'gynecology', 'ophthalmology', 'pediatrics'] as $code) {
            $c = $this->consultation('-1 hours', ['specialty_code' => $code, 'specialty_data' => ['legado' => ['nota' => 'x']]]);

            $this->update($c, ['specialty_code' => $code, 'specialty_data' => ['legado' => ['nota' => 'x']]])
                ->assertSessionHasNoErrors();
            $this->assertSame('PLAN CORREGIDO', $c->refresh()->plan, "Código {$code}");
        }
    }

    public function test_d03_editar_no_rechaza_valores_que_escribieron_los_importadores(): void
    {
        $c = $this->consultation('-1 hours');
        DB::table('consultations')->where('id', $c->id)->update(['temperature_c' => 27.5, 'weight_kg' => 650.25, 'reason' => str_repeat('Motivo largo importado. ', 100)]);
        $c->refresh();

        $this->update($c, [
            'temperature_c' => '27.5',
            'weight_kg' => '650.25',
            'reason' => $c->reason,
            'prescriptions' => [['medication' => 'Paracetamol 500 mg', 'dosage' => str_repeat('Una tableta cada ocho horas. ', 11), 'route' => str_repeat('Oral ', 25)]],
        ])->assertSessionHasNoErrors();

        $this->assertSame('PLAN CORREGIDO', $c->refresh()->plan);
    }

    public function test_d03_un_valor_cambiado_fuera_de_rango_se_sigue_rechazando(): void
    {
        $c = $this->consultation('-1 hours', ['temperature_c' => 36.5, 'specialty_code' => 'gyn']);

        $this->update($c, ['temperature_c' => '27.5'])->assertSessionHasErrors('temperature_c');
        $this->update($c, ['specialty_code' => 'GINECO_IMPORTADA'])->assertSessionHasErrors('specialty_code');
        $this->assertEquals(36.5, (float) $c->refresh()->temperature_c);
    }

    // ── D-08 / D-20 ─────────────────────────────────────────────────────────

    public function test_d08_d20_textos_mas_largos_que_su_columna_se_rechazan_con_mensaje(): void
    {
        $casos = [
            'surgical_note.diagnosis_pre_op' => ['surgical_note' => ['surgeon' => 'Cirujano', 'diagnosis_pre_op' => str_repeat('K35.8 - Apendicitis aguda, ', 12)]],
            'surgical_note.diagnosis_post_op' => ['surgical_note' => ['surgeon' => 'Cirujano', 'diagnosis_post_op' => str_repeat('a', 256)]],
            'surgical_note.surgeon' => ['surgical_note' => ['surgeon' => str_repeat('a', 192)]],
            'surgical_note.anesthesiologist' => ['surgical_note' => ['surgeon' => 'C', 'anesthesiologist' => str_repeat('a', 192)]],
            'surgical_note.assistants' => ['surgical_note' => ['surgeon' => 'C', 'assistants' => str_repeat('a', 192)]],
            'surgical_note.surgery_time' => ['surgical_note' => ['surgeon' => 'C', 'surgery_time' => 2147483648]],
            'vaccines.0.vaccine_name' => ['vaccines' => [['vaccine_name' => str_repeat('Vacuna combinada ', 8), 'dose_type' => '1ra Dosis']]],
            'vaccines.0.dose_type' => ['vaccines' => [['vaccine_name' => 'Influenza', 'dose_type' => str_repeat('a', 51)]]],
            'diagnoses.0.code' => ['diagnoses' => [['code' => str_repeat('A', 21), 'description' => 'Dx', 'type' => 'PERSONAL']]],
            'consult_charge' => ['consult_charge' => 100000000],
            'prescriptions.0.notes' => ['prescriptions' => [['medication' => 'M', 'notes' => str_repeat('a', 65536)]]],
            'study_orders.0.instructions' => ['study_orders' => [['study_name' => 'E', 'type' => 'Laboratorio', 'instructions' => str_repeat('a', 65536)]]],
            'medical_order.notes' => ['medical_order' => ['type' => 'Laboratorio', 'content' => '<p>Orden</p>', 'notes' => str_repeat('a', 65536)]],
            'virtual_doctor_notes' => ['virtual_doctor_notes' => str_repeat('a', 65536)],
        ];

        foreach ($casos as $campo => $datos) {
            $antes = Consultation::count();
            $response = $this->store($datos);

            $this->assertNotSame(500, $response->getStatusCode(), "{$campo} da error 500");
            $response->assertSessionHasErrors($campo);
            $this->assertSame($antes, Consultation::count(), "{$campo}: no debe guardarse nada");
        }
    }

    public function test_d08_reglas_de_longitud_no_pasan_de_la_columna(): void
    {
        $rules = (new \App\Http\Requests\Clinical\ConsultationStoreRequest)->rules();
        $mapa = [
            'clinic_or_hospital' => ['consultations', 'clinic_or_hospital'],
            'diagnoses.*.code' => ['consultation_diagnoses', 'code'],
            'diagnoses.*.description' => ['consultation_diagnoses', 'description'],
            'prescriptions.*.medication' => ['consultation_prescriptions', 'medication'],
            'prescriptions.*.dosage' => ['consultation_prescriptions', 'dosage'],
            'prescriptions.*.frequency' => ['consultation_prescriptions', 'frequency'],
            'prescriptions.*.duration' => ['consultation_prescriptions', 'duration'],
            'prescriptions.*.route' => ['consultation_prescriptions', 'route'],
            'prescriptions.*.presentation' => ['consultation_prescriptions', 'presentation'],
            'vaccines.*.vaccine_name' => ['consultation_vaccines', 'vaccine_name'],
            'vaccines.*.dose_type' => ['consultation_vaccines', 'dose_type'],
            'vaccines.*.lot_number' => ['consultation_vaccines', 'lot_number'],
            'vaccines.*.manufacturer' => ['consultation_vaccines', 'manufacturer'],
            'vaccines.*.vaccine_code' => ['consultation_vaccines', 'vaccine_code'],
            'surgical_note.surgeon' => ['consultation_surgical_notes', 'surgeon'],
            'surgical_note.anesthesiologist' => ['consultation_surgical_notes', 'anesthesiologist'],
            'surgical_note.assistants' => ['consultation_surgical_notes', 'assistants'],
            'surgical_note.diagnosis_pre_op' => ['consultation_surgical_notes', 'diagnosis_pre_op'],
            'surgical_note.diagnosis_post_op' => ['consultation_surgical_notes', 'diagnosis_post_op'],
            'study_orders.*.study_name' => ['consultation_study_orders', 'study_name'],
        ];

        foreach ($mapa as $campo => [$tabla, $columna]) {
            $largo = (int) DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', $tabla)->where('COLUMN_NAME', $columna)
                ->value('CHARACTER_MAXIMUM_LENGTH');
            $max = collect($rules[$campo] ?? [])->first(fn ($r) => is_string($r) && str_starts_with($r, 'max:'));

            $this->assertNotNull($max, "{$campo} no tiene máximo");
            $this->assertLessThanOrEqual($largo, (int) substr($max, 4), "{$campo} acepta más que {$tabla}.{$columna} ({$largo})");
        }
    }

    public function test_d20_vacuna_sin_dosis_no_truena(): void
    {
        $response = $this->store(['vaccines' => [['vaccine_name' => 'Influenza']]]);

        $this->assertNotSame(500, $response->getStatusCode());
        $response->assertSessionHasNoErrors();
        $this->assertSame(1, ConsultationVaccine::where('vaccine_name', 'Influenza')->count());
    }

    // ── D-09 ────────────────────────────────────────────────────────────────

    public function test_d09_duplicar_receta_conserva_el_grupo_controlado(): void
    {
        $c = $this->consultation('-2 days');
        ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Clonazepam 2 mg', 'dosage' => '1 tableta', 'controlled_group' => 'III']);

        $nueva = $this->actingAs($this->doctor)->postJson(route('v2.consultations.duplicate-prescription', $c))->assertOk()->json('consultation_id');

        $this->assertSame('III', ConsultationPrescription::where('consultation_id', $nueva)->value('controlled_group'));
    }

    // ── D-17 ────────────────────────────────────────────────────────────────

    public function test_d17_alta_desde_el_residente_queda_en_la_bitacora(): void
    {
        $cid = $this->actingAs($this->doctor)->postJson(route('v2.residente.consultation.confirm'), [
            'patient_id' => $this->patient->id, 'reason' => 'Desde el Residente',
        ])->assertOk()->json('consultation_id');

        $this->assertTrue(DB::table('audit_logs')->where('action', 'consultation.created')->where('entity_id', $cid)->exists());
    }

    public function test_d17_duplicar_receta_queda_en_la_bitacora(): void
    {
        $c = $this->consultation('-2 days');
        ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Losartán 50 mg', 'dosage' => '1 tableta']);

        $nueva = $this->actingAs($this->doctor)->postJson(route('v2.consultations.duplicate-prescription', $c))->assertOk()->json('consultation_id');

        $this->assertTrue(DB::table('audit_logs')->where('action', 'consultation.created')->where('entity_id', $nueva)->exists());
    }

    // ── D-10 / D-11 ─────────────────────────────────────────────────────────

    public function test_d10_residente_liga_ordenes_sin_tipo_o_con_tipo_libre(): void
    {
        $c = $this->consultation('-1 hours');
        $casos = [
            ['study_name' => 'Ultrasonido abdominal'],
            ['study_name' => 'Radiografía de tórax', 'type' => 'imagen'],
            ['study_name' => 'Electrocardiograma', 'type' => 'otro'],
            ['study_name' => 'Biometría hemática', 'type' => 'laboratorio'],
        ];

        foreach ($casos as $orden) {
            $this->actingAs($this->doctor)->postJson(route('v2.residente.study-order.confirm'), [
                'patient_id' => $this->patient->id, 'consultation_id' => $c->id, 'study_orders' => [$orden],
            ])->assertOk();
        }

        $this->assertSame(
            ['Biometría hemática' => 'Laboratorio', 'Electrocardiograma' => 'Gabinete', 'Radiografía de tórax' => 'Gabinete', 'Ultrasonido abdominal' => 'Gabinete'],
            ConsultationStudyOrder::where('consultation_id', $c->id)->orderBy('study_name')->pluck('type', 'study_name')->all(),
        );
    }

    public function test_n2_tipo_de_estudio_por_palabra_completa_y_sin_acentos(): void
    {
        // N2 (revisión 2026-11-28): «tac» casaba con «tacrolimus» y «us » con «virus ».
        $c = $this->consultation('-1 hours');

        $this->actingAs($this->doctor)->postJson(route('v2.residente.study-order.confirm'), [
            'patient_id' => $this->patient->id, 'consultation_id' => $c->id, 'study_orders' => [
                ['study_name' => 'Nivel sérico de tacrolimus', 'type' => 'otro'],
                ['study_name' => 'Carga viral virus hepatitis C'],
                ['study_name' => 'TAC de cráneo'],
                ['study_name' => 'US abdominal'],
                ['study_name' => 'TOMOGRAFIA de abdomen', 'type' => 'otro'],
            ],
        ])->assertOk();

        $this->assertSame(
            ['Carga viral virus hepatitis C' => 'Laboratorio', 'Nivel sérico de tacrolimus' => 'Laboratorio', 'TAC de cráneo' => 'Gabinete', 'TOMOGRAFIA de abdomen' => 'Gabinete', 'US abdominal' => 'Gabinete'],
            ConsultationStudyOrder::where('consultation_id', $c->id)->orderBy('study_name')->pluck('type', 'study_name')->all(),
        );
    }

    public function test_d10_residente_consulta_nueva_con_tipo_de_estudio_libre(): void
    {
        $cid = $this->actingAs($this->doctor)->postJson(route('v2.residente.consultation.confirm'), [
            'patient_id' => $this->patient->id, 'reason' => 'Control',
            'study_orders' => [['study_name' => 'Tomografía de cráneo', 'type' => 'imagen']],
        ])->assertOk()->json('consultation_id');

        $this->assertSame('Gabinete', ConsultationStudyOrder::where('consultation_id', $cid)->value('type'));
    }

    public function test_d11_residente_conserva_el_sistema_cie_del_diagnostico(): void
    {
        $cid = $this->actingAs($this->doctor)->postJson(route('v2.residente.consultation.confirm'), [
            'patient_id' => $this->patient->id,
            'reason' => 'Control sintético',
            'diagnoses' => [
                ['code_system' => 'icd10', 'code' => 'E11.9', 'description' => 'Diabetes mellitus tipo 2 sin complicaciones'],
                ['code_system' => 'icd11', 'code' => '5A11', 'description' => 'Diabetes mellitus tipo 2'],
            ],
        ])->assertOk()->json('consultation_id');

        $this->assertSame(
            ['5A11' => 'icd11', 'E11.9' => 'icd10'],
            DB::table('consultation_diagnoses')->where('consultation_id', $cid)->orderBy('code')->pluck('code_system', 'code')->all(),
        );
    }

    // ── D-15 ────────────────────────────────────────────────────────────────

    public function test_d15_dictado_sobre_consulta_existente_guarda_version_previa_y_bitacora(): void
    {
        $c = $this->consultation('-3 days', ['extra_notes' => null]);
        $this->actingAs($this->doctor);

        app(ApplyVoiceDictationToConsultationAction::class)($c->id, [
            'diagnoses' => [['description' => 'Cefalea tensional', 'cie10_code' => 'G44.2']],
            'patient_indications' => 'Hidratación abundante',
        ], $this->doctor->id);

        $version = ConsultationVersion::where('consultation_id', $c->id)->first();
        $this->assertNotNull($version, 'El dictado no guardó la versión previa');
        $this->assertSame($this->doctor->id, (int) $version->edited_by_user_id);
        $this->assertNull($version->snapshot['extra_notes'] ?? null, 'La versión debe ser el estado de antes del dictado');
        $this->assertTrue(DB::table('audit_logs')->where('action', 'consultation.updated')->where('entity_id', $c->id)->exists());
    }

    // ── D-18 ────────────────────────────────────────────────────────────────

    public function test_d18_editar_desde_la_pantalla_conserva_el_diagnostico_principal(): void
    {
        // El principal guardado no es el primero por id: Edit.vue lo carga primero y el servidor guarda por posición.
        $c = $this->consultation('-1 hours');
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'custom', 'code' => 'PERSONAL', 'description' => 'Dx secundario', 'is_primary' => false]);
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'custom', 'code' => 'PERSONAL', 'description' => 'Dx principal', 'is_primary' => true]);

        $this->actingAs($this->doctor)->put(route('v2.consultations.update', $c), $this->editPayload($c))->assertSessionHasNoErrors();

        $this->assertSame(
            ['Dx principal' => true, 'Dx secundario' => false],
            ConsultationDiagnosis::where('consultation_id', $c->id)->orderBy('description')->get()->pluck('is_primary', 'description')->all(),
        );
    }

    public function test_d18_editar_conserva_el_texto_guardado_del_diagnostico_de_catalogo(): void
    {
        $c = $this->consultation('-1 hours');
        $catalog = MedicalCatalog::create(['type' => 'CIE10', 'code' => 'J06.9', 'description' => 'Texto actual del catálogo']);
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => 'J06.9', 'description' => 'Texto que trajo el sistema anterior', 'is_primary' => true, 'medical_catalog_id' => $catalog->id]);

        $this->update($c, ['diagnoses' => [['id' => $catalog->id, 'code' => 'J06.9', 'description' => 'Texto que trajo el sistema anterior', 'type' => 'CIE10']]])
            ->assertSessionHasNoErrors();

        $this->assertSame('Texto que trajo el sistema anterior', ConsultationDiagnosis::where('consultation_id', $c->id)->value('description'));
    }

    public function test_d18_diagnostico_de_catalogo_sin_texto_toma_el_del_catalogo(): void
    {
        $catalog = MedicalCatalog::create(['type' => 'CIE10', 'code' => 'I10', 'description' => 'Hipertensión esencial (primaria)']);

        $this->store(['diagnoses' => [['id' => $catalog->id, 'type' => 'CIE10']]])->assertSessionHasNoErrors();

        $this->assertSame('Hipertensión esencial (primaria)', ConsultationDiagnosis::where('medical_catalog_id', $catalog->id)->value('description'));
    }

    public function test_d18_alta_sin_marca_de_principal_sigue_marcando_el_primero(): void
    {
        $this->store(['diagnoses' => [
            ['code' => 'PERSONAL', 'description' => 'Primero', 'type' => 'PERSONAL'],
            ['code' => 'PERSONAL', 'description' => 'Segundo', 'type' => 'PERSONAL'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(['Primero'], ConsultationDiagnosis::where('is_primary', true)->pluck('description')->all());
    }

    // ── Todo junto: guardar desde Editar sin tocar nada no cambia nada ──────

    public function test_guardar_desde_editar_sin_cambios_no_altera_lo_guardado(): void
    {
        $c = $this->fullConsultation();
        $antes = $this->clinicalState($c);

        $this->actingAs($this->doctor)->put(route('v2.consultations.update', $c), $this->editPayload($c))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals($antes, $this->clinicalState($c));
    }
}
