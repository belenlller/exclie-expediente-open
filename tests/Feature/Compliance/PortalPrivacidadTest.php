<?php

namespace Tests\Feature\Compliance;

use App\Domain\Privacy\Services\BusinessDays;
use App\Domain\Privacy\Services\PatientAiPermission;
use App\Domain\Privacy\Services\PatientRecordCopyBuilder;
use App\Models\ArcoRequest;
use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\IssuedDocument;
use App\Models\LegalAcceptance;
use App\Models\LegalDocument;
use App\Models\Patient;
use App\Models\PatientConsentEvent;
use App\Models\PatientRecordExport;
use App\Models\PatientRecordView;
use App\Models\SigningCertificate;
use App\Models\User;
use App\Models\UserCustomization;
use App\Notifications\ArcoRequestAnsweredNotification;
use App\Notifications\ArcoRequestReceivedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;
use ZipArchive;

/**
 * Portal del paciente y privacidad (Cumplimiento 2026, Fase 3 — LFPDPPP 2025): documentos firmados propios,
 * aceptación versionada, consentimientos/oposición a IA, Mi copia sin SOAP, ARCO con plazos y gate de despliegue.
 */
class PortalPrivacidadTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    private const SOAP = ['SOAP-SUBJ-7731', 'SOAP-OBJ-7731', 'SOAP-ANAL-7731', 'SOAP-PLAN-7731', 'SOAP-NOTA-7731', 'SOAP-EXPL-7731', 'SOAP-INTERR-7731'];

    private User $patientUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        Role::findOrCreate('Paciente', 'web');
        Role::findOrCreate('Super Admin', 'web');
        $this->patientUser = User::factory()->create([
            'current_organization_id' => $this->org->id, 'is_active' => true, 'is_onboarding_complete' => true,
            'password_changed_at' => now(), 'account_type' => User::ACCOUNT_PATIENT,
        ]);
        $this->patientUser->assignRole('Paciente');
        $this->patient->update(['user_id' => $this->patientUser->id]);
    }

    private function flag(bool $on): void
    {
        UserCustomization::updateOrCreate(['user_id' => $this->doctor->id], ['ux_overrides' => ['compliance_2026' => $on]]);
    }

    private function acceptAll(): void
    {
        $this->actingAs($this->patientUser)->get(route('c26.legal.accept'));
        foreach (LegalDocument::all() as $doc) {
            LegalAcceptance::create(['legal_document_id' => $doc->id, 'type' => $doc->type, 'version' => $doc->version,
                'user_id' => $this->patientUser->id, 'channel' => 'portal', 'accepted_at' => now()]);
        }
    }

    private function issuedDocument(Patient $patient, bool $visible = true): IssuedDocument
    {
        $cert = SigningCertificate::firstOrCreate(['serial_number' => 'TEST'], [
            'user_id' => $this->doctor->id, 'issuer_dn' => 'CN=Prueba', 'subject_rfc' => 'AAA010101AAA',
            'valid_from' => now()->subYear(), 'valid_to' => now()->addYear(), 'cer_der' => 'x', 'cer_sha256' => str_repeat('a', 64),
            'key_ciphertext' => 'x', 'key_nonce' => 'x', 'dek_wrapped' => 'x', 'kek_ref' => 'local', 'consent_version' => '1',
            'consent_accepted_at' => now(),
        ]);
        static $folio = 0;
        $folio++;

        return IssuedDocument::create([
            'uuid' => (string) Str::uuid(), 'verification_token' => Str::random(32), 'organization_id' => $patient->organization_id,
            'issuer_user_id' => $this->doctor->id, 'patient_id' => $patient->id, 'type' => 'prescription', 'series' => 'R',
            'folio' => $folio, 'folio_display' => "R-{$folio}", 'snapshot' => '{}', 'canonical_string' => '', 'content_sha256' => str_repeat('b', 64),
            'signature' => 'sig', 'certificate_id' => $cert->id, 'certificate_serial' => 'TEST', 'issued_at' => now(),
            'patient_visible' => $visible,
        ]);
    }

    private function consultationWithSoap(): Consultation
    {
        $c = Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id,
            'subjective' => self::SOAP[0], 'objective' => self::SOAP[1], 'assessment' => self::SOAP[2], 'plan' => self::SOAP[3],
            'extra_notes' => self::SOAP[4], 'physical_exam' => self::SOAP[5], 'review_of_systems' => self::SOAP[6],
        ]);
        ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => 'Paracetamol de prueba', 'dosage' => '500 mg',
            'frequency' => 'cada 8 horas', 'duration' => '3 días', 'route' => 'Oral']);

        return $c;
    }

    private function assertNoSoap(string $haystack): void
    {
        foreach (self::SOAP as $marker) {
            $this->assertStringNotContainsString($marker, $haystack, "Se filtró una nota SOAP: {$marker}");
        }
    }

    /**
     * Decisión de producto (2026-11-09): la Bóveda se abre a todos los pacientes; ya no depende del flag del médico.
     * Lo que sigue con flag es la reaceptación obligatoria del aviso al entrar.
     */
    public function test_sin_flag_del_medico_la_boveda_existe_y_no_se_exige_reaceptar_el_aviso(): void
    {
        $this->flag(false);
        $visible = $this->issuedDocument($this->patient);
        $oculto = $this->issuedDocument($this->patient, false);
        $ajeno = $this->issuedDocument(Patient::factory()->create(['organization_id' => $this->org->id]));
        $this->consultationWithSoap();

        // El portal no redirige a aceptar el aviso y anuncia la Bóveda en el menú.
        $this->actingAs($this->patientUser)->get(route('portal.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('abilities.portalVault', true)
                ->where('abilities.portalCompliance', false));
        $this->assertSame(0, LegalAcceptance::count());

        // Documentos firmados: solo los suyos y visibles.
        $this->get(route('c26.portal.signed-documents'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('V2/PatientPortal/SignedDocuments')
                ->has('documents', 1)->where('documents.0.uuid', $visible->uuid));
        $this->get(route('c26.portal.signed-documents.pdf', $oculto->uuid))->assertNotFound();
        $this->get(route('c26.portal.signed-documents.pdf', $ajeno->uuid))->assertNotFound();

        // Mi copia: sin SOAP.
        $copia = $this->get(route('c26.portal.copy'))->assertOk();
        $this->assertNoSoap(json_encode($copia->viewData('page')['props'], JSON_UNESCAPED_UNICODE));
        $this->get(route('c26.portal.copy.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Mi privacidad (incluye quién vio mi expediente) y sus acciones.
        $this->get(route('c26.portal.privacy'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('V2/PatientPortal/Privacy/Index')->has('consents')->has('access'));
        $this->assertTrue(PatientAiPermission::allows($this->patient));
        $this->post(route('c26.portal.privacy.consent'), ['purpose' => 'ai', 'status' => 'objected'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse(PatientAiPermission::allows($this->patient->fresh()));
    }

    public function test_la_boveda_no_existe_para_quien_no_es_paciente_ni_para_la_cuenta_sin_expediente(): void
    {
        $this->flag(false);

        // El médico no entra a las páginas del paciente (las rutas son role:Paciente).
        foreach (['c26.portal.privacy', 'c26.portal.signed-documents', 'c26.portal.copy'] as $name) {
            $this->actingAs($this->doctor)->get(route($name))->assertForbidden();
        }

        // Cuenta de paciente sin expediente ligado: no hay de quién mostrar copia ni privacidad.
        $sinExpediente = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true,
            'is_onboarding_complete' => true, 'password_changed_at' => now(), 'account_type' => User::ACCOUNT_PATIENT]);
        $sinExpediente->assignRole('Paciente');
        $this->actingAs($sinExpediente)->get(route('c26.portal.copy'))->assertNotFound();
        $this->actingAs($sinExpediente)->get(route('c26.portal.privacy'))->assertNotFound();
        $this->actingAs($sinExpediente)->get(route('c26.portal.signed-documents'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('documents', 0));
    }

    public function test_aceptacion_versionada_y_reaceptacion_al_cambiar_version(): void
    {
        $this->flag(true);

        $this->actingAs($this->patientUser)->get(route('portal.index'))->assertRedirect(route('c26.legal.accept'));
        $page = $this->actingAs($this->patientUser)->get(route('c26.legal.accept'))->assertOk();
        $ids = collect($page->viewData('page')['props']['documents'])->pluck('id')->all();
        $this->assertCount(2, $ids);

        $this->actingAs($this->patientUser)->post(route('c26.legal.accept.store'), ['documents' => $ids])->assertSessionHasErrors('accept');
        $this->actingAs($this->patientUser)->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
            ->post(route('c26.legal.accept.store'), ['documents' => $ids, 'accept' => '1'])->assertRedirect();

        $rows = LegalAcceptance::where('user_id', $this->patientUser->id)->get();
        $this->assertEqualsCanonicalizing(['privacy_integral', 'terms'], $rows->pluck('type')->all());
        $this->assertSame(['privacy_integral' => '2026-10-21', 'terms' => '2026-10-19'], $rows->pluck('version', 'type')->sortKeys()->all());
        $this->assertSame('10.1.2.3', $rows->first()->ip);
        $this->assertSame($this->patient->id, $rows->first()->patient_id);
        $this->assertSame(64, strlen(LegalDocument::where('type', 'privacy_integral')->value('content_sha256')));

        $this->actingAs($this->patientUser)->get(route('portal.index'))->assertOk();

        // Nueva versión del aviso → se vuelve a pedir solo ese documento.
        config(['privacy.documents.privacy_integral.version' => '2027-01-01']);
        $this->flushSession();
        $this->actingAs($this->patientUser)->get(route('portal.index'))->assertRedirect(route('c26.legal.accept'));
        $this->actingAs($this->patientUser)->get(route('c26.legal.accept'))
            ->assertInertia(fn (Assert $p) => $p->component('V2/Legal/Accept')->has('documents', 1)->where('documents.0.version', '2027-01-01'));
    }

    public function test_solo_ve_sus_documentos_firmados_visibles(): void
    {
        $this->flag(true);
        $this->acceptAll();
        $mine = $this->issuedDocument($this->patient);
        $hidden = $this->issuedDocument($this->patient, false);
        $other = $this->issuedDocument(Patient::factory()->create(['organization_id' => $this->org->id]));
        $mine->update(['status' => IssuedDocument::STATUS_CANCELLED, 'cancelled_at' => now(), 'cancellation_reason' => 'Dosis equivocada']);

        $this->actingAs($this->patientUser)->get(route('c26.portal.signed-documents'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('V2/PatientPortal/SignedDocuments')
                ->has('documents', 1)
                ->where('documents.0.uuid', $mine->uuid)
                ->where('documents.0.status', 'cancelled')
                ->where('documents.0.cancellation_reason', 'Dosis equivocada')
                ->where('documents.0.type_label', 'Receta'));

        $this->actingAs($this->patientUser)->get(route('c26.portal.signed-documents.pdf', $other->uuid))->assertNotFound();
        $this->actingAs($this->patientUser)->get(route('c26.portal.signed-documents.pdf', $hidden->uuid))->assertNotFound();
    }

    public function test_mi_copia_nunca_entrega_soap(): void
    {
        $this->flag(true);
        $this->acceptAll();
        $this->consultationWithSoap();

        $res = $this->actingAs($this->patientUser)->get(route('c26.portal.copy'))->assertOk();
        $props = json_encode($res->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
        $this->assertNoSoap($props);
        $this->assertStringContainsString('Paracetamol de prueba', $props);

        $copy = app(PatientRecordCopyBuilder::class)->build($this->patient);
        $this->assertNoSoap(json_encode($copy, JSON_UNESCAPED_UNICODE));
        $this->assertNoSoap(view('privacy.record-copy', ['copy' => $copy])->render());

        $this->actingAs($this->patientUser)->get(route('c26.portal.copy.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_descargar_mi_expediente_genera_zip_sin_soap(): void
    {
        Storage::fake('local');
        $this->flag(true);
        $this->acceptAll();
        $this->consultationWithSoap();
        $this->issuedDocument($this->patient);

        $this->actingAs($this->patientUser)->post(route('c26.portal.copy.export'))->assertSessionHasNoErrors();
        $export = PatientRecordExport::sole();
        $this->assertSame($export->status === 'failed' ? $export->error : 'ready', $export->status);

        $zipPath = Storage::disk('local')->path($export->path);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertNotFalse($zip->locateName('expediente.pdf'));
        $this->assertNotFalse($zip->locateName('LEEME.txt'));
        $zip->close();

        $this->actingAs($this->patientUser)->get(route('c26.portal.copy.download', $export->uuid))->assertOk();
        // Otro paciente no descarga el ZIP ajeno.
        $intruder = User::factory()->create(['is_active' => true, 'is_onboarding_complete' => true, 'password_changed_at' => now()]);
        $intruder->assignRole('Paciente');
        $this->actingAs($intruder)->get(route('c26.portal.copy.download', $export->uuid))->assertNotFound();
    }

    public function test_revocar_u_oponerse_a_ia_apaga_allows_con_bitacora(): void
    {
        $this->flag(true);
        $this->acceptAll();
        $second = Patient::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->patientUser->id]);
        $this->assertTrue(PatientAiPermission::allows($this->patient));

        $this->actingAs($this->patientUser)->post(route('c26.portal.privacy.consent'), ['purpose' => 'ai', 'status' => 'granted'])->assertSessionHasNoErrors();
        $this->assertTrue(PatientAiPermission::allows($this->patient));

        $this->actingAs($this->patientUser)->post(route('c26.portal.privacy.consent'), ['purpose' => 'ai', 'status' => 'revoked']);
        $this->assertFalse(PatientAiPermission::allows($this->patient));
        $this->assertFalse(PatientAiPermission::allows($second), 'La decisión es de la persona: aplica a todos sus expedientes.');

        $this->actingAs($this->patientUser)->post(route('c26.portal.privacy.consent'), ['purpose' => 'ai', 'status' => 'objected']);
        $this->assertFalse(PatientAiPermission::allows($this->patient));
        $this->actingAs($this->doctor)->getJson(route('c26.privacy.patient-ai', $this->patient->id))->assertOk()->assertJson(['allowed' => false]);

        // 'objected' solo existe para IA.
        $this->actingAs($this->patientUser)->post(route('c26.portal.privacy.consent'), ['purpose' => 'telemedicine', 'status' => 'objected'])
            ->assertSessionHasErrors('status');

        $events = PatientConsentEvent::where('patient_id', $this->patient->id)->where('purpose', 'ai')->orderBy('id')->get();
        $this->assertSame(['granted', 'revoked', 'objected'], $events->pluck('status')->all());
        $this->assertSame('revoked', $events->last()->previous_status);
    }

    public function test_arco_folio_plazos_en_dias_habiles_y_notificaciones(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-11-02 10:00:00'); // lunes; 16-nov-2026 es descanso (tercer lunes de noviembre)
        try {
            $this->flag(true);
            $this->acceptAll();

            $this->actingAs($this->patientUser)->post(route('c26.portal.privacy.arco'), [
                'right' => 'rectification', 'description' => 'Mi fecha de nacimiento está mal capturada.',
            ])->assertSessionHasNoErrors();

            $arco = ArcoRequest::sole();
            $this->assertMatchesRegularExpression('/^ARCO-2026-\d{6}$/', $arco->folio);
            $this->assertSame('2026-12-01', $arco->response_due_on->toDateString());
            $this->assertSame($this->doctor->id, $arco->responsible_user_id);
            Notification::assertSentTo($this->doctor, ArcoRequestReceivedNotification::class);

            // Otro médico no puede responder.
            $other = User::factory()->create(['is_active' => true, 'is_onboarding_complete' => true, 'current_organization_id' => $this->org->id]);
            $other->assignRole('Médico');
            $this->actingAs($other)->patch(route('c26.privacy.arco.update', $arco), ['action' => 'respond', 'resolution' => 'granted', 'text' => 'ok'])->assertForbidden();

            // Ampliación una sola vez (+20 días hábiles sobre el vencimiento).
            $this->actingAs($this->doctor)->patch(route('c26.privacy.arco.update', $arco), ['action' => 'extend', 'text' => 'Necesito revisar el expediente físico.'])->assertSessionHasNoErrors();
            $this->assertSame(BusinessDays::add(Carbon::parse('2026-12-01'), 20)->toDateString(), $arco->fresh()->response_due_on->toDateString());
            $this->actingAs($this->doctor)->patch(route('c26.privacy.arco.update', $arco), ['action' => 'extend', 'text' => 'Otra vez'])->assertSessionHasErrors('action');

            Carbon::setTestNow('2026-11-10 09:00:00');
            $this->actingAs($this->doctor)->patch(route('c26.privacy.arco.update', $arco), ['action' => 'respond', 'resolution' => 'granted', 'text' => 'Se corrige la fecha.'])->assertSessionHasNoErrors();
            $arco->refresh();
            $this->assertSame(ArcoRequest::STATUS_ANSWERED, $arco->status);
            // 15 días hábiles desde el 10-nov saltando el 16-nov: 2026-12-02.
            $this->assertSame('2026-12-02', $arco->effective_due_on->toDateString());
            Notification::assertSentTo($this->patientUser, ArcoRequestAnsweredNotification::class);

            $this->actingAs($this->doctor)->patch(route('c26.privacy.arco.update', $arco), ['action' => 'complete'])->assertSessionHasNoErrors();
            $this->assertSame(ArcoRequest::STATUS_COMPLETED, $arco->fresh()->status);
            $this->assertSame(['received', 'extend', 'respond', 'complete'], $arco->events()->pluck('event')->all());

            $this->actingAs($this->doctor)->get(route('c26.privacy.arco.index'))->assertOk()
                ->assertInertia(fn (Assert $p) => $p->component('V2/Privacy/ArcoPanel')->has('requests', 1));
            $this->actingAs($other)->get(route('c26.privacy.arco.index'))->assertOk()
                ->assertInertia(fn (Assert $p) => $p->has('requests', 0));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dias_habiles_respetan_descansos_obligatorios(): void
    {
        $this->assertContains('2026-02-02', BusinessDays::holidays(2026));
        $this->assertContains('2026-03-16', BusinessDays::holidays(2026));
        $this->assertContains('2026-11-16', BusinessDays::holidays(2026));
        $this->assertContains('2030-10-01', BusinessDays::holidays(2030));
        $this->assertNotContains('2026-10-01', BusinessDays::holidays(2026));
        // Viernes 18-dic-2026 + 5 hábiles salta fin de semana y el 25: 28-dic.
        $this->assertSame('2026-12-28', BusinessDays::add(Carbon::parse('2026-12-18'), 5)->toDateString());
    }

    public function test_quien_vio_mi_expediente_sin_ips(): void
    {
        $this->flag(true);
        $this->acceptAll();
        PatientRecordView::create(['patient_id' => $this->patient->id, 'user_id' => $this->doctor->id,
            'organization_id' => $this->org->id, 'action' => 'view_expediente', 'ip' => '203.0.113.9']);

        $res = $this->actingAs($this->patientUser)->get(route('c26.portal.privacy'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('V2/PatientPortal/Privacy/Index')
                ->where('access.views.0.who.name', 'Dra. Prueba')
                ->where('access.views.0.action', 'Abrió tu expediente')
                ->where('access.current_access.0.role', 'owner'));
        $this->assertStringNotContainsString('203.0.113.9', json_encode($res->viewData('page')['props']));
    }

    /**
     * SGSI A.8.15 (anexo M-005): la copia completa del expediente es PHI que sale del sistema como archivo;
     * cada descarga, en PDF o en ZIP, deja fila en patient_record_views con quién, ruta, IP y navegador.
     * El paciente no se ve a sí mismo en «Quién vio mi expediente» (RecordAccessTimeline filtra su usuario).
     */
    public function test_descargar_mi_copia_en_pdf_queda_en_la_bitacora_de_accesos(): void
    {
        $this->flag(true);
        $this->acceptAll();

        $this->actingAs($this->patientUser)->get(route('c26.portal.copy'))->assertOk();
        $this->assertSame(0, PatientRecordView::where('action', 'download_record_copy')->count(), 'Ver la página no es descargar.');

        $this->actingAs($this->patientUser)->withHeader('User-Agent', 'NavegadorDePrueba/1.0')
            ->get(route('c26.portal.copy.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');

        $row = PatientRecordView::where('action', 'download_record_copy')->sole();
        $this->assertSame($this->patient->id, (int) $row->patient_id);
        $this->assertSame($this->patientUser->id, (int) $row->user_id);
        $this->assertSame('c26.portal.copy.pdf', $row->route);
        $this->assertNotEmpty($row->ip);
        $this->assertSame('NavegadorDePrueba/1.0', $row->user_agent);

        // La propia descarga no aparece al paciente como si fuera un tercero.
        $this->actingAs($this->patientUser)->get(route('c26.portal.privacy'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('access.views', []));
    }

    public function test_descargar_mi_copia_en_zip_queda_en_la_bitacora_y_el_intento_ajeno_no(): void
    {
        Storage::fake('local');
        $this->flag(true);
        $this->acceptAll();

        $this->actingAs($this->patientUser)->post(route('c26.portal.copy.export'))->assertSessionHasNoErrors();
        $export = PatientRecordExport::sole();
        $this->assertSame($export->status === 'failed' ? $export->error : 'ready', $export->status);
        $this->assertSame(0, PatientRecordView::where('action', 'download_record_copy')->count(), 'Pedir el ZIP no es descargarlo.');

        $intruder = User::factory()->create(['is_active' => true, 'is_onboarding_complete' => true, 'password_changed_at' => now()]);
        $intruder->assignRole('Paciente');
        $this->actingAs($intruder)->get(route('c26.portal.copy.download', $export->uuid))->assertNotFound();
        $this->assertSame(0, PatientRecordView::where('action', 'download_record_copy')->count(), 'Un 404 no deja rastro de descarga.');

        $this->actingAs($this->patientUser)->get(route('c26.portal.copy.download', $export->uuid))->assertOk();

        $row = PatientRecordView::where('action', 'download_record_copy')->sole();
        $this->assertSame($this->patient->id, (int) $row->patient_id);
        $this->assertSame($this->patientUser->id, (int) $row->user_id);
        $this->assertSame('c26.portal.copy.download', $row->route);
        $this->assertNotEmpty($row->ip);
    }
}
