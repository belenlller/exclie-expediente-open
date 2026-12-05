<?php

namespace Tests\Feature\Compliance;

use App\Models\BiosignalStudy;
use App\Models\Consultation;
use App\Models\ConsultationDiagnosis;
use App\Models\ConsultationOrder;
use App\Models\ConsultationStudyOrder;
use App\Models\IssuedDocument;
use App\Models\Patient;
use App\Models\RadiologyReport;
use App\Models\RadiologyReportAmendment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cumplimiento 2026, Fases 2.5/5/6: el motor de firma emite orden de estudios, informe, referencia, constancia, nota
 * de consulta, informe radiológico e informe de bioseñales con folio propio, PDF con QR y verificación pública que
 * no muestra contenido clínico.
 */
class DocumentosFirmadosTiposTest extends TestCase
{
    use EfirmaTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEfirma();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function consultation(array $attrs = []): Consultation
    {
        return Consultation::factory()->create($attrs + ['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id, 'consulted_at' => '2019-06-01 09:30:00']);
    }

    private function consultationWithOrder(): Consultation
    {
        $c = $this->consultation();
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p><p>Química sanguínea de 6 elementos</p>', 'notes' => 'Ayuno de 8 horas']);
        ConsultationDiagnosis::create(['consultation_id' => $c->id, 'code_system' => 'icd10', 'code' => 'E11', 'description' => 'Diabetes mellitus tipo 2', 'is_primary' => true]);

        return $c;
    }

    private function patientFullName(): string
    {
        return $this->patient->first_name.' '.$this->patient->paternal_last_name;
    }

    public function test_orden_de_estudios_firmada_verificable_y_sustituible(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consultationWithOrder();

        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertOk()
            ->assertJsonPath('documents.0.folio', 'O-000001');
        $doc = IssuedDocument::sole();
        $this->assertSame('study_order', $doc->type);
        $this->assertTrue($doc->patient_visible);
        $s = $doc->snapshotData();
        $this->assertSame('Biometría hemática'."\n".'Química sanguínea de 6 elementos', $s['content']['estudios'][0]['estudio']);
        $this->assertSame(['E11 — Diabetes mellitus tipo 2 (principal)'], $s['content']['diagnostico_presuntivo']);
        $this->assertSame('Av. Prueba 100, Chihuahua', $s['issuer']['domicilio']);

        $this->get('/v/'.$doc->verification_token)->assertOk()->assertSee('Orden de estudios')->assertSee('Biometría hemática')
            ->assertSee('Documento auténtico y vigente')->assertDontSee('Diabetes')->assertDontSee($this->patientFullName());
        $this->actingAs($this->doctor)->get(route('issued-documents.pdf', $doc))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Sin cambios no se vuelve a emitir; con cambios, la nueva sustituye (cancelación firmada) a la anterior.
        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertStatus(422);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Gabinete', 'content' => 'Radiografía de tórax PA']);
        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertOk()->assertJsonPath('documents.0.folio', 'O-000002');
        $old = $doc->fresh();
        $new = IssuedDocument::where('folio', 2)->sole();
        $this->assertTrue($old->isCancelled());
        $this->assertSame($new->id, $old->replaced_by_id);
        $this->assertSame($old->id, $new->replaces_id);
        $this->get('/v/'.$old->verification_token)->assertSee('CANCELADO')->assertSee('O-000002');

        $this->signing($cookie)->postJson(route('issued-documents.cancel', $new), ['reason' => 'Estudio equivocado'])->assertOk();
        $this->assertTrue($new->fresh()->isCancelled());
    }

    public function test_orden_solo_con_estudios_estructurados_se_firma(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consultation();
        ConsultationStudyOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'study_name' => 'Hemoglobina glucosilada (HbA1c)', 'instructions' => 'Ayuno no necesario']);
        ConsultationStudyOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'study_name' => 'Perfil de lípidos']);

        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertOk()->assertJsonPath('documents.0.folio', 'O-000001');
        $estudios = array_column(IssuedDocument::sole()->snapshotData()['content']['estudios'], 'estudio');
        $this->assertSame(['Hemoglobina glucosilada (HbA1c)', 'Perfil de lípidos'], $estudios);
    }

    public function test_orden_sin_estudios_o_firma_bloqueada_no_emite(): void
    {
        $this->uploadEfirma();
        $c = $this->consultationWithOrder();
        $this->actingAs($this->doctor)->postJson(route('issued-documents.study-order', $c))->assertStatus(423);

        $cookie = $this->unlockEfirma();
        $this->signing($cookie)->postJson(route('issued-documents.study-order', $this->consultation()))->assertStatus(422)->assertJsonValidationErrors('orden');
        $this->assertSame(0, IssuedDocument::count());
    }

    public function test_informe_referencia_y_constancia_redactados_por_el_medico(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consultation();

        $this->signing($cookie)->postJson(route('issued-documents.narrative', [$c, 'informe']), [])->assertStatus(422)->assertJsonValidationErrors('cuerpo');

        $this->signing($cookie)->postJson(route('issued-documents.narrative', [$c, 'informe']), [
            'destinatario' => 'A quien corresponda', 'cuerpo' => 'Paciente con evolución favorable tras tratamiento.', 'diagnostico' => 'Faringitis aguda',
        ])->assertOk()->assertJsonPath('documents.0.folio', 'IM-000001');
        $this->signing($cookie)->postJson(route('issued-documents.narrative', [$c, 'referencia']), [
            'modalidad' => 'referencia', 'establecimiento_destino' => 'Hospital General', 'servicio_destino' => 'Cardiología',
            'motivo' => 'Valoración por soplo', 'resumen_clinico' => 'Soplo sistólico grado II/VI de reciente aparición.',
        ])->assertOk()->assertJsonPath('documents.0.folio', 'REF-000001');
        $this->signing($cookie)->postJson(route('issued-documents.narrative', [$c, 'constancia']), [
            'cuerpo' => 'Se hace constar que acudió a consulta y requiere reposo.', 'reposo_desde' => '2019-06-01', 'reposo_hasta' => '2019-06-03',
        ])->assertOk()->assertJsonPath('documents.0.folio', 'CM-000001');

        $informe = IssuedDocument::where('type', 'medical_report')->sole();
        $referencia = IssuedDocument::where('type', 'referral')->sole();
        $constancia = IssuedDocument::where('type', 'medical_certificate')->sole();

        $this->get('/v/'.$informe->verification_token)->assertOk()->assertSee('Informe médico')->assertDontSee('Faringitis')->assertDontSee('evolución favorable');
        $this->get('/v/'.$referencia->verification_token)->assertOk()->assertSee('Referencia')->assertDontSee('Soplo')->assertDontSee('Cardiología');
        $this->get('/v/'.$constancia->verification_token)->assertOk()->assertSee('Constancia médica')->assertSee('01/06/2019')->assertSee('03/06/2019')
            ->assertDontSee('requiere reposo');

        foreach ([$informe, $referencia, $constancia] as $doc) {
            $this->actingAs($this->doctor)->get(route('issued-documents.pdf', $doc))->assertOk()->assertHeader('content-type', 'application/pdf');
        }

        // Varios informes por consulta son válidos (no se sustituyen).
        $this->signing($cookie)->postJson(route('issued-documents.narrative', [$c, 'informe']), ['cuerpo' => 'Segundo informe para la aseguradora.'])
            ->assertOk()->assertJsonPath('documents.0.folio', 'IM-000002');
        $this->assertSame(0, IssuedDocument::where('status', 'cancelled')->count());

        $list = $this->actingAs($this->doctor)->getJson(route('issued-documents.by-source', ['consulta', $c->id]))->assertOk();
        $this->assertCount(4, $list->json('documents'));
    }

    public function test_gate_apagado_rol_no_medico_y_paciente_ajeno(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consultationWithOrder();
        $report = RadiologyReport::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'findings_text' => 'Sin alteraciones', 'status' => 'draft']);

        $legacy = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $legacy->assignRole('Médico');
        $this->patient->doctors()->attach($legacy->id, ['role' => 'guest', 'access_granted_at' => now()]);
        $assistant = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $assistant->assignRole(Role::findOrCreate('Asistente', 'web'));
        \App\Models\UserCustomization::create(['user_id' => $assistant->id, 'ux_overrides' => ['compliance_2026' => true]]);
        $this->patient->doctors()->attach($assistant->id, ['role' => 'guest', 'access_granted_at' => now()]);

        foreach ([$legacy, $assistant] as $u) {
            $this->signing($cookie, $u)->postJson(route('issued-documents.study-order', $c))->assertForbidden();
            $this->signing($cookie, $u)->postJson(route('issued-documents.consultation-note', $c))->assertForbidden();
            $this->signing($cookie, $u)->postJson(route('issued-documents.narrative', [$c, 'constancia']), ['cuerpo' => 'Texto de prueba de constancia'])->assertForbidden();
            $this->signing($cookie, $u)->postJson(route('issued-documents.radiology', [$this->patient, $report]))->assertForbidden();
        }
        $this->actingAs($legacy)->getJson(route('issued-documents.by-source', ['consulta', $c->id]))->assertForbidden();

        // Médico con el programa pero sin acceso al paciente: 404.
        $other = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $other->assignRole('Médico');
        \App\Models\UserCustomization::create(['user_id' => $other->id, 'ux_overrides' => ['compliance_2026' => true]]);
        $this->signing($cookie, $other)->postJson(route('issued-documents.radiology', [$this->patient, $report]))->assertNotFound();

        $this->assertSame(0, IssuedDocument::count());
        $this->assertSame('draft', $report->fresh()->status);
    }

    public function test_informe_radiologico_firmado_y_reemitido_tras_adenda(): void
    {
        $cookie = $this->unlockEfirma();
        $report = RadiologyReport::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'status' => 'draft',
            'generated_by' => 'ai', 'ai_model' => 'medgemma', 'modality' => 'CR', 'body_part' => 'Tórax',
            'findings_text' => 'Opacidad en lóbulo inferior derecho.', 'impression_text' => 'Neumonía basal derecha.']);

        $this->signing($cookie)->postJson(route('issued-documents.radiology', [$this->patient, $report]))->assertOk()
            ->assertJsonPath('documents.0.folio', 'RX-000001');
        $report->refresh();
        $this->assertSame('signed', $report->status);
        $this->assertSame($this->doctor->id, $report->signed_by_user_id);
        $doc = IssuedDocument::sole();
        $this->assertStringContainsString('inteligencia artificial', $doc->snapshotData()['content']['elaboracion']);
        $this->get('/v/'.$doc->verification_token)->assertOk()->assertSee('Informe radiológico')->assertSee('Tórax')
            ->assertDontSee('Neumonía')->assertDontSee('Opacidad');

        // Ya firmado y sin cambios: no se duplica.
        $this->signing($cookie)->postJson(route('issued-documents.radiology', [$this->patient, $report]))->assertStatus(422);

        // Adenda (flujo existente) → versión nueva que sustituye a la anterior.
        $this->actingAs($this->doctor)->postJson(route('clinical.patients.radiology-reports.amend', [$this->patient, $report]), [
            'reason' => 'Se corrige lateralidad', 'new_impression' => 'Neumonía basal izquierda.',
        ])->assertOk();
        $this->assertSame(1, RadiologyReportAmendment::count());
        $this->signing($cookie)->postJson(route('issued-documents.radiology', [$this->patient, $report]))->assertOk()
            ->assertJsonPath('documents.0.folio', 'RX-000002');
        $this->assertTrue($doc->fresh()->isCancelled());
        $new = IssuedDocument::where('folio', 2)->sole();
        $this->assertSame('Se corrige lateralidad', $new->snapshotData()['content']['adendas'][0]['motivo']);
        $this->actingAs($this->doctor)->get(route('issued-documents.pdf', $new))->assertOk();
        $this->assertCount(2, $this->actingAs($this->doctor)->getJson(route('issued-documents.by-source', ['radiologia', $report->id]))->json('documents'));
    }

    public function test_informe_de_bioseñales_redactado_por_el_especialista(): void
    {
        $cookie = $this->unlockEfirma();
        $study = BiosignalStudy::create(['patient_id' => $this->patient->id, 'organization_id' => $this->org->id, 'file_type' => 'edf',
            'specialty' => 'neurologia', 'original_filename' => 'estudio.edf', 'storage_path' => 'x/estudio.edf', 'status' => 'ready',
            'uploaded_by' => $this->doctor->id]);

        $this->signing($cookie)->postJson(route('issued-documents.biosignal', [$this->patient, $study]), ['hallazgos' => 'corto'])
            ->assertStatus(422)->assertJsonValidationErrors(['hallazgos', 'conclusion']);
        $this->signing($cookie)->postJson(route('issued-documents.biosignal', [$this->patient, $study]), [
            'tecnica' => 'Sistema 10-20, 21 canales', 'hallazgos' => 'Ritmo de fondo alfa de 10 Hz, simétrico y reactivo.',
            'conclusion' => 'EEG dentro de parámetros normales para la edad.',
        ])->assertOk()->assertJsonPath('documents.0.folio', 'BS-000001');

        $doc = IssuedDocument::sole();
        $this->assertSame('biosignal_report', $doc->type);
        $this->assertSame('EDF', $doc->snapshotData()['content']['tipo_estudio']);
        $this->get('/v/'.$doc->verification_token)->assertOk()->assertSee('Informe de bioseñales')->assertSee('EDF')
            ->assertDontSee('alfa')->assertDontSee('parámetros normales');
        $this->actingAs($this->doctor)->get(route('issued-documents.pdf', $doc))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame('http://127.0.0.1:8001', config('services.biosignal_engine.url'));
    }

    public function test_nota_de_consulta_firmada_no_la_ve_el_paciente(): void
    {
        $cookie = $this->unlockEfirma();
        $c = $this->consultation(['reason' => 'Dolor de garganta', 'subjective' => 'Odinofagia de 2 días', 'assessment' => 'Faringitis', 'plan' => 'Analgésico']);

        $this->signing($cookie)->postJson(route('issued-documents.consultation-note', $c))->assertOk()->assertJsonPath('documents.0.folio', 'NC-000001');
        $doc = IssuedDocument::sole();
        $this->assertFalse($doc->patient_visible);
        $this->assertSame('Odinofagia de 2 días', $doc->snapshotData()['content']['subjetivo']);
        $this->get('/v/'.$doc->verification_token)->assertOk()->assertSee('Nota médica')->assertSee('confidencial')
            ->assertDontSee('Odinofagia')->assertDontSee('Faringitis');

        $owner = User::factory()->create();
        $owner->assignRole('Paciente');
        Patient::withoutGlobalScopes()->whereKey($this->patient->id)->update(['user_id' => $owner->id]);
        $this->actingAs($owner)->get(route('issued-documents.pdf', $doc))->assertNotFound();
        $this->actingAs($this->doctor)->get(route('issued-documents.pdf', $doc))->assertOk();

        // Sin cambios no se vuelve a firmar; tras editar la consulta, la versión nueva sustituye a la anterior.
        $this->signing($cookie)->postJson(route('issued-documents.consultation-note', $c))->assertStatus(422);
        $c->update(['plan' => 'Analgésico y control en 3 días']);
        $this->signing($cookie)->postJson(route('issued-documents.consultation-note', $c))->assertOk()->assertJsonPath('documents.0.folio', 'NC-000002');
        $this->assertTrue($doc->fresh()->isCancelled());

        // Un médico con acceso al paciente pero que no es autor ni titular no firma la nota de otro.
        $guest = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $guest->assignRole('Médico');
        \App\Models\UserCustomization::create(['user_id' => $guest->id, 'ux_overrides' => ['compliance_2026' => true]]);
        $this->patient->doctors()->attach($guest->id, ['role' => 'consultant', 'access_granted_at' => now()]);
        $this->signing($cookie, $guest)->postJson(route('issued-documents.consultation-note', $c))->assertStatus(403);
    }
}
