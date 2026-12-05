<?php

namespace Tests\Feature\Clinical;

use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationPrescription;
use App\Models\PatientAllergy;
use App\Models\RadiologyUpload;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Expediente del paciente (rediseño del 28-nov-2026): pestañas solo con contenido y su cuenta,
 * resumen clínico, avisos y lectura de una consulta sin salir. Datos ficticios.
 */
class ExpedienteVistaTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    /** Consultas SQL de `show` medidas en el código anterior al rediseño con historiaLarga() (a87eccb2). */
    private const CONSULTAS_SQL_ANTES = 57;

    /**
     * Lo que agrega el sello de la bitácora (29-nov-2026) a la lectura que registra `show`, después del commit: el
     * candado de la cadena del establecimiento, la huella anterior, lo pendiente y el sello (4).
     */
    private const LECTURAS_DE_LA_BITACORA = 4;

    /**
     * La primera vez que un establecimiento escribe en una bitácora se crea su cadena, una sola vez: ver que no existe,
     * que hay algo sellable, el arranque global, si el establecimiento es demo (queda en la huella del arranque), crearla
     * y volver a tomarla (6 más). En esta prueba el establecimiento siempre es nuevo.
     */
    private const CREAR_LA_CADENA = 6;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        \Spatie\Permission\Models\Permission::findOrCreate('ver consultas', 'web');
        \Spatie\Permission\Models\Role::findByName('Médico', 'web')->givePermissionTo('ver consultas');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function consulta(User $autor, string $at, array $attrs = [], array $dx = [], array $rx = []): Consultation
    {
        $c = Consultation::withoutGlobalScopes()->create(array_merge(
            Consultation::factory()->raw(),
            [
                'organization_id' => $this->org->id,
                'patient_id' => $this->patient->id,
                'created_by_user_id' => $autor->id,
                'consulted_at' => $at,
            ],
            $attrs,
        ));
        foreach ($dx as $i => $d) {
            ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => $d[0],
                'description' => $d[1], 'is_primary' => $i === 0]);
        }
        foreach ($rx as $m) {
            ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => $m, 'dosage' => '1 tableta', 'frequency' => 'cada 12 h']);
        }

        return $c;
    }

    private function resultado(string $fecha, array $attrs = []): ClinicalResult
    {
        return ClinicalResult::withoutGlobalScopes()->create($attrs + ['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'title' => 'Química sanguínea', 'observed_at' => $fecha, 'created_by_user_id' => $this->doctor->id]);
    }

    private function historiaLarga(): void
    {
        $this->consulta($this->doctor, '2026-03-03 12:40:00', [], [['E11', 'Diabetes tipo 2'], ['I10', 'Hipertensión arterial']], ['Medicamento A 850 mg', 'Medicamento B 50 mg']);
        $this->consulta($this->doctor, '2026-10-14 10:05:00', [], [['E78', 'Dislipidemia']], ['Medicamento C 20 mg']);
        $this->consulta($this->doctor, '2026-11-26 19:20:00', ['bp_systolic' => 128, 'bp_diastolic' => 82, 'weight_kg' => 78], [['E11', 'Diabetes tipo 2']], ['Medicamento A 850 mg', 'Medicamento B 50 mg']);
        foreach (['2026-10-10', '2026-11-18'] as $d) {
            $this->resultado($d);
        }
    }

    /** Médico del mismo consultorio con acceso al paciente pero solo a las consultas que él crea. */
    private function medicoSoloSusConsultas(): User
    {
        $otro = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $otro->assignRole('Médico');
        $otro->organizations()->attach($this->org->id);
        $this->patient->doctors()->attach($otro->id, ['role' => 'guest', 'access_granted_at' => now(),
            'permissions' => json_encode(['view_all_consultations' => false])]);

        return $otro;
    }

    private function informeAseguradora(Consultation $c, User $autor): void
    {
        DB::table('consultation_insurance_reports')->insert(['consultation_id' => $c->id, 'user_id' => $autor->id,
            'aseguradora_key' => 'axa', 'aseguradora_name' => 'Aseguradora de prueba', 'pdf_path' => 'x.pdf', 'pdf_filename' => 'x.pdf',
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function ver(User $user)
    {
        return $this->actingAs($user)->get(route('v2.patients.show', $this->patient->id))->assertOk();
    }

    public function test_paciente_nuevo_sin_nada_solo_tiene_historial(): void
    {
        $this->ver($this->doctor)->assertInertia(fn ($page) => $page
            ->component('V2/Patients/Show')
            ->where('tabCounts', [
                'recetas' => 0, 'resultados' => 0, 'archivos_medico' => 0, 'seguros' => 0, 'fotos' => 0,
                'biosignals' => 0, 'radiologia' => 0, 'dermatomas' => 0, 'cuestionarios' => 0,
                'radiologia_en_proceso' => 0, 'radiologia_con_falla' => 0,
            ])
            ->where('clinicalSummary.last_vitals', null)
            ->where('clinicalSummary.medications', null)
            ->where('clinicalSummary.diagnoses', [])
            ->where('allergyState.status', 'unknown'));
    }

    public function test_cuentas_y_resumen_clinico_de_un_paciente_con_historia(): void
    {
        $this->historiaLarga();

        $this->ver($this->doctor)->assertInertia(fn ($page) => $page
            ->where('tabCounts.recetas', 3)
            ->where('tabCounts.resultados', 2)
            ->where('tabCounts.seguros', 0)
            ->where('tabCounts.radiologia', 0)
            ->where('clinicalSummary.last_vitals.date', '2026-11-26T19:20:00')
            ->where('clinicalSummary.last_vitals.items.0.key', 'bp')
            ->where('clinicalSummary.last_vitals.items.0.value', '128/82')
            ->where('clinicalSummary.medications.date', '2026-11-26T19:20:00')
            ->where('clinicalSummary.medications.items', fn ($items) => collect($items)->pluck('medication')->all() === ['Medicamento A 850 mg', 'Medicamento B 50 mg'])
            ->where('clinicalSummary.diagnoses', function ($dx) {
                $dx = collect($dx)->keyBy('label');

                return $dx->keys()->all() === ['Diabetes tipo 2', 'Dislipidemia', 'Hipertensión arterial']
                    && $dx['Diabetes tipo 2']['since'] === '2026-03-03'
                    && $dx['Diabetes tipo 2']['last'] === '2026-11-26';
            })
            ->where('clinicalSummary.last_visit_at', '2026-11-26T19:20:00'));
    }

    public function test_medico_con_acceso_solo_a_sus_consultas_no_recibe_datos_de_consultas_ajenas(): void
    {
        $ajena = $this->consulta($this->doctor, '2026-10-14 10:05:00', [], [['E78', 'Dx de la consulta ajena']], ['Medicamento ajeno']);
        $this->informeAseguradora($ajena, $this->doctor);
        $otro = $this->medicoSoloSusConsultas();
        $propia = $this->consulta($otro, '2026-11-20 09:00:00', ['bp_systolic' => 110, 'bp_diastolic' => 70], [['J00', 'Dx propio']], ['Medicamento propio']);
        $this->informeAseguradora($propia, $otro);

        $this->ver($otro)->assertInertia(fn ($page) => $page
            ->where('permissions.can_view_all_consultations', false)
            ->where('tabCounts.recetas', 1)
            ->where('tabCounts.seguros', 1)
            ->where('historicalDiagnoses', fn ($d) => collect($d)->pluck('name')->all() === ['Dx propio'])
            ->where('patientConsultations', fn ($c) => collect($c)->pluck('id')->all() === [$propia->id])
            ->where('insuranceReports', fn ($r) => collect($r)->pluck('consultation_id')->all() === [$propia->id])
            ->where('clinicalSummary.diagnoses', fn ($d) => collect($d)->pluck('label')->all() === ['Dx propio'])
            ->where('clinicalSummary.medications.consultation_id', $propia->id)
            ->where('vitalSignsChart.blood_pressure', fn ($p) => count($p) === 1));

        // El titular sí ve las dos.
        $this->ver($this->doctor)->assertInertia(fn ($page) => $page
            ->where('tabCounts.recetas', 2)
            ->where('tabCounts.seguros', 2)
            ->where('patientConsultations', fn ($c) => count($c) === 2));
    }

    public function test_alergias_y_valores_fuera_de_rango_llegan_como_avisos(): void
    {
        PatientAllergy::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'allergy_type' => 'MEDICAMENTO', 'allergen' => 'Alérgeno de prueba', 'severity' => 'ANAFILAXIA', 'is_active' => true,
            'created_by_user_id' => $this->doctor->id]);
        DB::table('reference_ranges')->insert(['vital_key' => 'bp_sys', 'age_min_months' => 0, 'age_max_months' => 2400, 'sex' => '*',
            'normal_min' => 90, 'normal_max' => 120, 'warn_min' => 80, 'warn_max' => 140, 'critical_min' => 0, 'critical_max' => 0]);
        $this->consulta($this->doctor, '2026-11-26 19:20:00', ['bp_systolic' => 165, 'bp_diastolic' => 95, 'pulse' => 70]);
        $alto = $this->resultado('2026-11-18', ['numeric_value' => 250, 'unit' => 'mg/dL', 'reference_range' => '70-100']);
        $normal = $this->resultado('2026-11-17', ['numeric_value' => 85, 'unit' => 'mg/dL', 'reference_range' => '70-100']);
        $sinRango = $this->resultado('2026-11-16', ['numeric_value' => 85]);

        $this->ver($this->doctor)->assertInertia(fn ($page) => $page
            ->where('allergyState.status', 'present')
            ->where('allergyState.allergies.0.allergen', 'Alérgeno de prueba')
            ->where('allergyState.allergies.0.severity', 'ANAFILAXIA')
            ->where('clinicalSummary.last_vitals.items.0.status', 'fuera')
            ->where("resultFlags.{$alto->id}", 'alto')
            ->missing("resultFlags.{$normal->id}")
            ->missing("resultFlags.{$sinRango->id}"));
    }

    public function test_la_cuenta_de_radiologia_es_la_misma_que_la_lista_de_estudios(): void
    {
        RadiologyUpload::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'uploaded_by_user_id' => $this->doctor->id,
            'upload_uuid' => (string) Str::uuid(), 'status' => 'completed', 'original_name' => 'estudio.zip',
            'file_path' => "patients/{$this->patient->id}/radiology/dicom/estudio.zip",
            'studies_json' => [['study_instance_uid' => '1.2.3.4', 'description' => 'TC de prueba']]]);
        RadiologyUpload::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'uploaded_by_user_id' => $this->doctor->id,
            'upload_uuid' => (string) Str::uuid(), 'status' => 'completed', 'original_name' => 'Enlace PACS',
            'studies_json' => [['pacs_url_enc' => 'cifrado', 'description' => 'Enlace'], ['pacs_url_enc' => 'cifrado2']]]);
        RadiologyUpload::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'uploaded_by_user_id' => $this->doctor->id,
            'upload_uuid' => (string) Str::uuid(), 'status' => 'failed', 'studies_json' => [['study_instance_uid' => '9.9']]]);
        // El ZIP respaldado por un estudio con UID no se cuenta dos veces; el otro DICOM local sí.
        StoredFile::create(['uploaded_by_user_id' => $this->doctor->id, 'disk' => 'local', 'path' => "patients/{$this->patient->id}/radiology/dicom/estudio.zip", 'original_name' => 'estudio.zip', 'mime_type' => 'application/zip', 'size_bytes' => 10]);
        StoredFile::create(['uploaded_by_user_id' => $this->doctor->id, 'disk' => 'local', 'path' => "patients/{$this->patient->id}/dicom/otro.zip", 'original_name' => 'otro.zip', 'mime_type' => 'application/zip', 'size_bytes' => 10]);

        $total = $this->actingAs($this->doctor)
            ->getJson(route('clinical.patients.pacs.studies', $this->patient->id))
            ->assertOk()
            ->json('total');
        $this->assertSame(3, $total);

        $this->ver($this->doctor)->assertInertia(fn ($page) => $page
            ->where('tabCounts.radiologia', $total)
            ->where('radiologyUploads', fn ($u) => collect($u)->every(fn ($row) => ! array_key_exists('file_path', (array) $row))));
    }

    public function test_leer_una_consulta_sin_salir_respeta_la_politica_de_la_consulta(): void
    {
        $ajena = $this->consulta($this->doctor, '2026-10-14 10:05:00', ['reason' => 'Motivo de la consulta ajena', 'plan' => 'Plan ajeno'], [['E78', 'Dislipidemia']], ['Medicamento C 20 mg']);
        $otro = $this->medicoSoloSusConsultas();
        $propia = $this->consulta($otro, '2026-11-20 09:00:00', ['reason' => 'Motivo propio', 'plan' => 'Plan propio'], [['J00', 'Dx propio']], ['Medicamento propio']);

        $url = fn (Consultation $c) => route('clinical.patients.consultations.quick-view', [$this->patient->id, $c->id]);

        // El médico que solo ve sus consultas no puede leer la ajena desde la línea de tiempo.
        $this->actingAs($otro)->getJson($url($ajena))->assertForbidden();
        $this->actingAs($otro)->getJson($url($propia))->assertOk()
            ->assertJsonPath('consultation.notes.Motivo', 'Motivo propio')
            ->assertJsonPath('consultation.notes.Plan (P)', 'Plan propio')
            ->assertJsonPath('consultation.diagnoses.0.description', 'Dx propio')
            ->assertJsonPath('consultation.prescriptions.0.medication', 'Medicamento propio');

        // El titular lee las dos, y la lectura queda en la bitácora del expediente.
        $this->actingAs($this->doctor)->getJson($url($ajena))->assertOk()->assertJsonPath('consultation.notes.Plan (P)', 'Plan ajeno');
        $this->assertTrue(DB::table('patient_record_views')->where('user_id', $this->doctor->id)->where('action', 'view_consultation')->exists());

        // Una consulta que no es de ese paciente: 404.
        $otroPaciente = \App\Models\Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $otroPaciente->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $this->actingAs($this->doctor)->getJson(route('clinical.patients.consultations.quick-view', [$otroPaciente->id, $ajena->id]))->assertNotFound();
    }

    public function test_cargas_de_radiologia_en_proceso_o_con_falla_cuentan_como_contenido(): void
    {
        foreach (['processing', 'failed', 'uploading'] as $estado) {
            RadiologyUpload::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'uploaded_by_user_id' => $this->doctor->id,
                'upload_uuid' => (string) Str::uuid(), 'status' => $estado, 'original_name' => "carga-{$estado}.zip"]);
        }

        // Sin estudios terminados, pero con cargas que la pestaña muestra en su aviso (PacsController::studies).
        $pendientes = $this->actingAs($this->doctor)->getJson(route('clinical.patients.pacs.studies', $this->patient->id))
            ->assertOk()->json('pending_uploads');
        $this->assertCount(3, $pendientes);

        $this->ver($this->doctor)->assertInertia(fn ($page) => $page
            ->where('tabCounts.radiologia', 0)
            ->where('tabCounts.radiologia_en_proceso', 2)
            ->where('tabCounts.radiologia_con_falla', 1)
            ->where('radiologyUploads', []));
    }

    public function test_la_lectura_al_lado_trae_ordenes_y_nota_quirurgica_y_respeta_la_politica(): void
    {
        $ajena = $this->consulta($this->doctor, '2026-10-14 10:05:00', ['reason' => 'Motivo ajeno'], [['E78', 'Dislipidemia']], ['Medicamento C 20 mg']);
        \App\Models\ConsultationOrder::create(['consultation_id' => $ajena->id, 'type' => 'Laboratorio', 'content' => '<p>Perfil de lípidos <b>en ayuno</b></p>', 'notes' => 'Nota de la orden']);
        \App\Models\ConsultationStudyOrder::create(['consultation_id' => $ajena->id, 'study_name' => 'Ultrasonido de prueba', 'instructions' => 'Con vejiga llena', 'type' => 'Gabinete']);
        \App\Models\ConsultationSurgicalNote::create(['consultation_id' => $ajena->id, 'surgeon' => 'Cirujano de prueba', 'procedure_description' => 'Procedimiento de prueba', 'surgery_time' => 45]);
        $otro = $this->medicoSoloSusConsultas();
        $propia = $this->consulta($otro, '2026-11-20 09:00:00', ['reason' => 'Motivo propio']);
        $url = fn (Consultation $c) => route('v2.patients.consultations.lectura', [$this->patient->id, $c->id]);

        $this->actingAs($this->doctor)->getJson($url($ajena))->assertOk()
            ->assertJsonPath('consultation.notes.Motivo', 'Motivo ajeno')
            ->assertJsonPath('consultation.prescriptions.0.medication', 'Medicamento C 20 mg')
            ->assertJsonPath('consultation.orders.0.type', 'Laboratorio')
            ->assertJsonPath('consultation.orders.0.content', '<p>Perfil de lípidos <b>en ayuno</b></p>')
            ->assertJsonPath('consultation.orders.0.notes', 'Nota de la orden')
            ->assertJsonPath('consultation.study_orders.0.study_name', 'Ultrasonido de prueba')
            ->assertJsonPath('consultation.study_orders.0.instructions', 'Con vejiga llena')
            ->assertJsonPath('consultation.surgical_note.Cirujano', 'Cirujano de prueba')
            ->assertJsonPath('consultation.surgical_note.Procedimiento', 'Procedimiento de prueba')
            ->assertJsonPath('consultation.surgical_note.Tiempo quirúrgico (min)', '45');
        $this->assertTrue(DB::table('patient_record_views')->where('user_id', $this->doctor->id)
            ->where('action', 'view_consultation')->where('route', 'v2.patients.consultations.lectura')->exists());

        // Médico que solo ve sus consultas: la ajena no, la suya sí (sin órdenes ni nota quirúrgica).
        $this->actingAs($otro)->getJson($url($ajena))->assertForbidden();
        $this->actingAs($otro)->getJson($url($propia))->assertOk()
            ->assertJsonPath('consultation.notes.Motivo', 'Motivo propio')
            ->assertJsonPath('consultation.orders', [])
            ->assertJsonPath('consultation.study_orders', [])
            ->assertJsonPath('consultation.surgical_note', null);

        // Consulta de otro paciente: 404.
        $otroPaciente = \App\Models\Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $otroPaciente->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $this->actingAs($this->doctor)->getJson(route('v2.patients.consultations.lectura', [$otroPaciente->id, $ajena->id]))->assertNotFound();
    }

    public function test_las_recargas_parciales_no_suman_lecturas_a_la_bitacora(): void
    {
        $lecturas = fn () => DB::table('patient_record_views')->where('patient_id', $this->patient->id)
            ->where('user_id', $this->doctor->id)->where('action', 'view_expediente')->count();

        $version = $this->ver($this->doctor)->viewData('page')['version'];
        $this->assertSame(1, $lecturas());

        $parcial = fn () => $this->actingAs($this->doctor)->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'V2/Patients/Show',
            'X-Inertia-Partial-Data' => 'tabCounts,timeline',
        ])->get(route('v2.patients.show', $this->patient->id));

        $parcial()->assertOk()->assertJsonPath('props.tabCounts.recetas', 0);
        $parcial()->assertOk();
        $this->assertSame(1, $lecturas(), 'las recargas parciales tras la visita no suman');

        // Sin una lectura reciente (o con el encabezado puesto a mano), la petición parcial sí se registra.
        $this->travel(31)->minutes();
        $parcial()->assertOk();
        $this->assertSame(2, $lecturas());

        // Una visita completa siempre se registra.
        $this->flushHeaders();
        $this->ver($this->doctor);
        $this->assertSame(3, $lecturas());
    }

    public function test_el_expediente_no_hace_mas_consultas_sql_que_antes(): void
    {
        $this->historiaLarga();

        $n = 0;
        DB::listen(function () use (&$n) {
            $n++;
        });
        $this->ver($this->doctor);

        fwrite(STDERR, "\n[expediente] consultas SQL de show: {$n} (antes ".self::CONSULTAS_SQL_ANTES.")\n");
        $this->assertLessThanOrEqual(self::CONSULTAS_SQL_ANTES + self::LECTURAS_DE_LA_BITACORA + self::CREAR_LA_CADENA, $n);

        // Con la cadena ya creada, cada vista solo paga el sello.
        $this->flushHeaders();
        $n = 0;
        $this->ver($this->doctor);
        fwrite(STDERR, "[expediente] consultas SQL de show con la cadena creada: {$n}\n");
        $this->assertLessThanOrEqual(self::CONSULTAS_SQL_ANTES + self::LECTURAS_DE_LA_BITACORA, $n);
    }
}
