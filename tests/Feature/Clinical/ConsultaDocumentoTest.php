<?php

namespace Tests\Feature\Clinical;

use App\Models\Consultation;
use App\Models\MedicalCatalog;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Pantalla nueva de captura de consulta («la nota como documento», V2/Consultations/CreateDocumento): misma
 * autorización y mismas propiedades que la de hoy, y guardar desde ella crea exactamente lo mismo que el envío
 * equivalente de la pantalla de hoy. Datos ficticios.
 */
class ConsultaDocumentoTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    /** Propiedades que entrega ConsultationController::create. */
    private const PROPS = [
        'patients', 'doctors', 'patient', 'preselected_patient_id', 'is_first_time_prop', 'historicalDiagnoses',
        'services', 'diets_enabled', 'lastObstetricFum', 'gynObPrefill', 'consultation_count', 'invitationToken',
        'initialSpecialtyCode', 'initialSpecialtyData', 'allergyState',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
    }

    private function page(TestResponse $response): array
    {
        return $response->assertOk()->viewData('page');
    }

    // ── Autorización ─────────────────────────────────────────────────────────

    public function test_sin_sesion_las_dos_pantallas_mandan_al_inicio_de_sesion(): void
    {
        $this->get(route('v2.consultations.create'))->assertRedirect(route('login'));
        $this->get(route('v2.consultations.create-documento'))->assertRedirect(route('login'));
    }

    public function test_un_paciente_no_entra_a_ninguna_de_las_dos(): void
    {
        Role::findOrCreate('Paciente', 'web');
        $paciente = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $paciente->assignRole('Paciente');
        $paciente->organizations()->attach($this->org->id);

        $this->actingAs($paciente)->get(route('v2.consultations.create'))->assertForbidden();
        $this->actingAs($paciente)->get(route('v2.consultations.create-documento'))->assertForbidden();
    }

    public function test_un_medico_de_otra_organizacion_no_entra_a_ninguna_de_las_dos(): void
    {
        $otraOrg = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $ajeno = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $otraOrg->id]);
        $ajeno->assignRole('Médico');
        // Sin membresía en su organización actual: access-clinical lo niega.

        $this->actingAs($ajeno)->get(route('v2.consultations.create'))->assertForbidden();
        $this->actingAs($ajeno)->get(route('v2.consultations.create-documento'))->assertForbidden();
    }

    // ── Apagador en el servidor ──────────────────────────────────────────────

    public function test_encendida_por_omision_se_sirve_y_avisa_que_esta_disponible(): void
    {
        $this->assertTrue(config('consulta_documento.activa'), 'config/consulta_documento.php la trae encendida');

        $this->actingAs($this->doctor)->getJson(route('v2.consultations.create-documento.disponible'))
            ->assertOk()->assertExactJson(['activa' => true]);
        $this->assertSame('V2/Consultations/CreateDocumento', $this->page($this->actingAs($this->doctor)
            ->get(route('v2.consultations.create-documento', ['patient' => $this->patient->id])))['component']);
    }

    public function test_apagada_manda_a_la_pantalla_de_hoy_con_sus_parametros_y_no_se_ofrece(): void
    {
        config(['consulta_documento.activa' => false]);

        $this->actingAs($this->doctor)
            ->get(route('v2.consultations.create-documento', ['patient' => $this->patient->id, 'invitation' => 'abc']))
            ->assertRedirect(route('v2.consultations.create', ['patient' => $this->patient->id, 'invitation' => 'abc']));
        $this->actingAs($this->doctor)->getJson(route('v2.consultations.create-documento.disponible'))
            ->assertOk()->assertExactJson(['activa' => false]);
        // La pantalla de hoy no cambia.
        $this->assertSame('V2/Consultations/Create', $this->page($this->actingAs($this->doctor)
            ->get(route('v2.consultations.create', ['patient' => $this->patient->id])))['component']);
    }

    public function test_la_disponibilidad_pide_la_misma_autorizacion(): void
    {
        $this->getJson(route('v2.consultations.create-documento.disponible'))->assertUnauthorized();
        Role::findOrCreate('Paciente', 'web');
        $paciente = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $paciente->assignRole('Paciente');
        $paciente->organizations()->attach($this->org->id);
        $this->actingAs($paciente)->getJson(route('v2.consultations.create-documento.disponible'))->assertForbidden();
    }

    // ── Paciente que el médico no ve (arreglo urgente ya en producción) ──────

    public function test_guardar_un_paciente_ajeno_se_rechaza_como_error_del_campo_paciente(): void
    {
        // La pantalla nueva manda lo mismo que la de hoy; el rechazo llega como error de validación en patient_id,
        // que el aviso de la pantalla muestra como «Paciente: …» (resumenErrores → apartado «datos»).
        $otraOrg = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $ajena = Patient::factory()->create(['organization_id' => $otraOrg->id]);
        $antes = Consultation::withoutGlobalScopes()->count();

        $this->actingAs($this->doctor)
            ->from(route('v2.consultations.create-documento', ['patient' => $ajena->id]))
            ->post(route('v2.consultations.store'), $this->envio($ajena, [], []))
            ->assertRedirect(route('v2.consultations.create-documento', ['patient' => $ajena->id]))
            ->assertSessionHasErrors('patient_id');
        $this->assertSame($antes, Consultation::withoutGlobalScopes()->count());
    }

    // ── Mismas propiedades ───────────────────────────────────────────────────

    public function test_entrega_las_mismas_propiedades_que_la_pantalla_de_hoy_con_paciente(): void
    {
        $this->storeConsultation(['prescriptions' => [['medication' => 'Medicamento A 10 mg', 'dosage' => '1 tableta']]])
            ->assertSessionHasNoErrors();
        $this->doctor->forceFill(['default_specialty_code' => 'peds'])->save();

        $hoy = $this->page($this->actingAs($this->doctor)->get(route('v2.consultations.create', ['patient' => $this->patient->id])));
        $nueva = $this->page($this->actingAs($this->doctor)->get(route('v2.consultations.create-documento', ['patient' => $this->patient->id])));

        $this->assertSame('V2/Consultations/Create', $hoy['component'], 'la pantalla de hoy no cambia');
        $this->assertSame('V2/Consultations/CreateDocumento', $nueva['component']);
        foreach (self::PROPS as $prop) {
            $this->assertArrayHasKey($prop, $nueva['props'], "falta {$prop}");
        }
        $this->assertEquals(Arr::only($hoy['props'], self::PROPS), Arr::only($nueva['props'], self::PROPS));
        $this->assertSame($this->patient->id, $nueva['props']['patient']['id']);
        $this->assertSame('peds', $nueva['props']['initialSpecialtyCode']);
        $this->assertNotEmpty($nueva['props']['patient']['consultations'][0]['prescriptions'], 'trae la última receta para «Repetir»');
    }

    public function test_entrega_las_mismas_propiedades_sin_paciente_y_con_paciente_ajeno(): void
    {
        $sinPaciente = fn (string $r) => $this->page($this->actingAs($this->doctor)->get(route($r)))['props'];
        $this->assertEquals(Arr::only($sinPaciente('v2.consultations.create'), self::PROPS), Arr::only($sinPaciente('v2.consultations.create-documento'), self::PROPS));

        // Paciente de otra organización: ninguna de las dos lo carga.
        $otraOrg = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $ajena = Patient::factory()->create(['organization_id' => $otraOrg->id]);
        $conAjena = fn (string $r) => $this->page($this->actingAs($this->doctor)->get(route($r, ['patient_id' => $ajena->id])))['props'];
        $hoy = $conAjena('v2.consultations.create');
        $nueva = $conAjena('v2.consultations.create-documento');
        $this->assertNull($nueva['patient']);
        $this->assertEquals(Arr::only($hoy, self::PROPS), Arr::only($nueva, self::PROPS));
    }

    // ── Mismo guardado ───────────────────────────────────────────────────────

    /** Segundo paciente del mismo médico, con la misma consulta anterior, para comparar los dos envíos por separado. */
    private function pacienteConRecetaAnterior(): Patient
    {
        $p = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $p->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $this->actingAs($this->doctor)->post(route('v2.consultations.store'), [
            'patient_id' => $p->id,
            'consulted_at' => '2026-11-26T10:00',
            'reason' => 'Control',
            'prescriptions' => [
                ['medication' => 'Medicamento A 850 mg', 'dosage' => '1 tableta', 'frequency' => 'Cada 12 horas', 'duration' => '90 días', 'route' => 'Oral', 'presentation' => 'Tabletas'],
                ['medication' => 'Medicamento B 50 mg', 'dosage' => '1 tableta', 'frequency' => 'Cada 24 horas', 'duration' => '90 días', 'route' => 'Oral', 'controlled_group' => 'IV'],
            ],
        ])->assertSessionHasNoErrors();

        return $p;
    }

    /**
     * Lo que manda CreateDocumento.vue: el formulario de Create.vue (formularioInicial) con todos los apartados
     * llenos. Los renglones de receta tienen la forma de renglonParaFormulario (los de «Repetir la última receta»)
     * y el diagnóstico aceptado de «De este paciente» llega como la entrada del catálogo, igual que al elegirlo
     * en el buscador.
     */
    private function envio(Patient $p, array $diagnosticos, array $receta): array
    {
        return [
            'patient_id' => $p->id, 'doctor_id' => null, 'consulted_at' => '2026-11-28T17:30',
            'visit_kind' => 'SUBSECUENTE', 'service_id' => null, 'clinic_or_hospital' => '', 'consult_charge' => 350,
            'diagnoses' => $diagnosticos,
            'prescriptions' => $receta,
            'medical_order' => ['type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>', 'notes' => ''],
            'vaccines' => [[
                'vaccine_name' => 'Vacuna de prueba', 'dose_type' => 'Única', 'application_date' => '2026-11-28',
                'lot_number' => 'L-001', 'expiry_date' => '2027-11-28', 'manufacturer' => 'Fabricante X',
                'vaccine_code' => 'VX', 'notes' => '',
            ]],
            'surgical_note' => [
                'surgeon' => 'Cirujano de prueba', 'anesthesiologist' => '', 'assistants' => '',
                'diagnosis_pre_op' => 'E11 - Diabetes mellitus tipo 2', 'diagnosis_post_op' => '', 'surgery_time' => 40,
                'findings' => 'Sin incidentes', 'procedure_description' => 'Procedimiento menor',
            ],
            'specialty_code' => 'peds', 'specialty_data' => ['crecimiento' => ['percentil' => '50']], 'specialty_visual_data' => [],
            'invitation_token' => null,
            'pulse' => 76, 'bp_systolic' => 126, 'bp_diastolic' => 80, 'respiratory_rate' => 16, 'temperature_c' => 36.6,
            'oxygen_saturation' => 97, 'glucose_mg_dl' => 110, 'weight_kg' => 77, 'height_m' => 1.63, 'bmi' => 29,
            'allergy_status' => 'present',
            'allergies' => [['allergen' => 'Penicilina', 'allergy_type' => 'MEDICAMENTO', 'severity' => 'GRAVE', 'reaction_description' => '']],
            'reason' => 'Control de glucosa', 'subjective' => 'Refiere buen apego.', 'objective' => 'Sin edema.',
            'assessment' => 'Diabetes en control parcial.', 'plan' => 'Continuar tratamiento.', 'extra_notes' => 'Nota adicional',
            'review_of_systems' => 'Sin datos relevantes', 'physical_exam' => 'Pies sin lesiones',
            'medical_notes' => '', 'photos' => [], 'external_pacs_link' => '',
            'virtual_doctor_notes' => "--- Consulta IA (28/11/2026 17:31) ---\n**Pregunta:** prueba\n\nrespuesta\n\n",
        ];
    }

    /** Lo guardado, sin ids, fechas de sistema ni el paciente, para comparar dos consultas. */
    private function huella(Consultation $c): array
    {
        $sin = fn ($m) => Arr::except($m->getAttributes(), ['id', 'consultation_id', 'patient_id', 'created_at', 'updated_at', 'deleted_at']);

        return [
            'consulta' => Arr::except($sin($c), ['public_id', 'uuid']),
            'diagnosticos' => $c->diagnoses()->orderBy('id')->get()->map($sin)->all(),
            'receta' => $c->prescriptions()->orderBy('id')->get()->map($sin)->all(),
            'ordenes' => $c->orders()->orderBy('id')->get()->map($sin)->all(),
            'vacunas' => $c->vaccines()->orderBy('id')->get()->map($sin)->all(),
            'quirurgica' => $c->surgicalNote ? $sin($c->surgicalNote) : null,
            'estudios' => $c->studyOrders()->orderBy('id')->get()->map($sin)->all(),
        ];
    }

    private function guardar(array $payload): Consultation
    {
        $antes = Consultation::withoutGlobalScopes()->max('id') ?? 0;
        $this->actingAs($this->doctor)->post(route('v2.consultations.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $nuevas = Consultation::withoutGlobalScopes()->where('id', '>', $antes)->get();
        $this->assertCount(1, $nuevas, 'un envío crea una sola consulta');

        return $nuevas->first();
    }

    public function test_guardar_desde_la_pantalla_nueva_crea_lo_mismo_que_la_de_hoy_sin_duplicados(): void
    {
        $dx = MedicalCatalog::create(['code' => 'E11', 'description' => 'Diabetes mellitus tipo 2', 'type' => 'CIE10']);
        $dx2 = MedicalCatalog::create(['code' => 'I10', 'description' => 'Hipertensión esencial', 'type' => 'CIE10']);

        $pNueva = $this->pacienteConRecetaAnterior();
        $pHoy = $this->pacienteConRecetaAnterior();

        // Pantalla nueva: «Repetir la última receta» copia los renglones de la consulta anterior (forma de
        // renglonParaFormulario) y se agrega uno más; el diagnóstico de «De este paciente» llega como catálogo.
        $anterior = Consultation::withoutGlobalScopes()->where('patient_id', $pNueva->id)->firstOrFail();
        $repetidos = $anterior->prescriptions()->orderBy('id')->get()->map(fn ($r) => [
            'medication' => $r->medication, 'medication_id' => $r->medication_id, 'dosage' => $r->dosage ?? '',
            'frequency' => $r->frequency ?? '', 'duration' => $r->duration ?? '', 'notes' => $r->notes ?? '',
            'route' => $r->route ?? '', 'generic_name' => null, 'presentation' => $r->presentation ?? '',
            'controlled_group' => $r->controlled_group ?: null,
        ])->all();
        $nuevo = ['medication' => 'Medicamento C 5 mg', 'medication_id' => null, 'dosage' => '1 tableta', 'frequency' => 'Cada 24 horas',
            'duration' => '30 días', 'notes' => '', 'route' => 'Oral', 'generic_name' => null, 'presentation' => '', 'controlled_group' => null];
        $catalogo = fn (MedicalCatalog $m) => ['id' => $m->id, 'code' => $m->code, 'description' => $m->description, 'type' => $m->type, 'mapped_cie10_code' => null, 'mapped_cie11_code' => null];

        $cNueva = $this->guardar($this->envio($pNueva, [$catalogo($dx), $catalogo($dx2)], [...$repetidos, $nuevo]));

        // Pantalla de hoy: el médico escribe la misma receta a mano y elige los mismos diagnósticos en el buscador.
        $aMano = [
            ['medication' => 'Medicamento A 850 mg', 'medication_id' => null, 'dosage' => '1 tableta', 'frequency' => 'Cada 12 horas', 'duration' => '90 días', 'notes' => '', 'route' => 'Oral', 'generic_name' => null, 'presentation' => 'Tabletas', 'controlled_group' => null],
            ['medication' => 'Medicamento B 50 mg', 'medication_id' => null, 'dosage' => '1 tableta', 'frequency' => 'Cada 24 horas', 'duration' => '90 días', 'notes' => '', 'route' => 'Oral', 'generic_name' => null, 'presentation' => '', 'controlled_group' => 'IV'],
            $nuevo,
        ];
        $cHoy = $this->guardar($this->envio($pHoy, [$catalogo($dx), $catalogo($dx2)], $aMano));

        $this->assertEquals($this->huella($cHoy), $this->huella($cNueva));

        // Sin duplicados: cada paciente tiene la consulta anterior y la nueva; «Repetir» no creó otra consulta.
        $this->assertSame(2, Consultation::withoutGlobalScopes()->where('patient_id', $pNueva->id)->count());
        $this->assertSame(2, Consultation::withoutGlobalScopes()->where('patient_id', $pHoy->id)->count());
        $this->assertSame(3, $cNueva->prescriptions()->count());
        $this->assertSame(2, $cNueva->diagnoses()->count());
        $this->assertTrue((bool) $cNueva->diagnoses()->orderBy('id')->first()->is_primary, 'el primero es el principal, como hoy');
        $this->assertSame(1, $cNueva->orders()->count());
        $this->assertSame(1, $cNueva->vaccines()->count());
        $this->assertNotNull($cNueva->surgicalNote);
        $this->assertSame(2, $anterior->prescriptions()->count(), 'la receta anterior queda intacta');
        $this->assertSame(
            PatientAllergy::withoutGlobalScopes()->where('patient_id', $pHoy->id)->count(),
            PatientAllergy::withoutGlobalScopes()->where('patient_id', $pNueva->id)->count(),
        );
        $this->assertSame(1, PatientAllergy::withoutGlobalScopes()->where('patient_id', $pNueva->id)->count());
    }

    public function test_un_diagnostico_previo_sin_catalogo_se_guarda_con_codigo_y_descripcion(): void
    {
        // Si la búsqueda del catálogo no lo encuentra, la pantalla manda código y descripción (diagnosticoParaFormulario).
        $c = $this->guardar($this->envio($this->patient, [
            ['id' => null, 'code' => 'XX9', 'description' => 'Diagnóstico previo sin catálogo', 'type' => 'CIE10'],
            ['id' => null, 'code' => 'PERSONAL', 'description' => 'Diagnóstico personal previo', 'type' => 'PERSONAL'],
        ], []));

        $dx = $c->diagnoses()->orderBy('id')->get();
        $this->assertCount(2, $dx);
        $this->assertSame(['icd10', 'XX9', 'Diagnóstico previo sin catálogo', null], [$dx[0]->code_system, $dx[0]->code, $dx[0]->description, $dx[0]->medical_catalog_id]);
        $this->assertSame(['custom', 'PERSONAL'], [$dx[1]->code_system, $dx[1]->code]);
    }
}
