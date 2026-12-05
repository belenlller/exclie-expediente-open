<?php

namespace Tests\Feature\Compliance;

use App\Domain\Signing\Services\CanonicalJson;
use App\Domain\Signing\Services\OcspChecker;
use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\IssuedDocument;
use App\Models\Patient;
use App\Models\SigningCertificate;
use App\Models\SigningEvent;
use App\Models\User;
use App\Models\UserCustomization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use LogicException;
use Spatie\Permission\Models\Role;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * e.firma en custodia + receta firmada con QR verificable (Cumplimiento 2026, Fase 2). Usa los certificados de PRUEBA
 * del SAT (AAA010101AAA, tests/fixtures/efirma); vencieron en 2021, así que la fecha se fija en 2019.
 */
class EfirmaDocumentosFirmadosTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    private const PASS = '12345678a';

    private string $fx;

    private string $ocspResult = 'good';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2019-06-01 10:00:00');
        $this->setUpQualityContext();
        Role::findOrCreate('Paciente', 'web');
        // El cliente de pruebas no conserva la cookie de sesión entre peticiones: se prueba la cookie de la ventana sola.
        config(['signing.custodian' => 'local', 'signing.verify_chain' => false, 'signing.bind_session' => false]);
        $this->fx = base_path('tests/fixtures/efirma');
        $this->app->instance(OcspChecker::class, new class($this) extends OcspChecker
        {
            public function __construct(private $t) {}

            public function check(string $certPem, ?string $issuerPem): string
            {
                return $this->t->ocsp();
            }
        });
        $this->doctor->update(['rfc' => 'AAA010101AAA', 'professional_license' => '1234567', 'institution' => 'UNAM',
            'consultory_address' => 'Av. Prueba 100, Chihuahua', 'specialty' => null]);
        UserCustomization::create(['user_id' => $this->doctor->id, 'ux_overrides' => ['compliance_2026' => true]]);
        $this->doctor->unsetRelation('customization');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function ocsp(): string
    {
        return $this->ocspResult;
    }

    private function upload(array $over = [])
    {
        return $this->actingAs($this->doctor)->post(route('v2.settings.efirma.store'), $over + [
            'cer' => UploadedFile::fake()->createWithContent('e.cer', file_get_contents("{$this->fx}/FIEL_AAA010101AAA_certificate.cer")),
            'key' => UploadedFile::fake()->createWithContent('e.key', file_get_contents("{$this->fx}/FIEL_AAA010101AAA_private_key.key")),
            'password' => self::PASS,
            'acepta_custodia' => '1',
        ]);
    }

    private function unlock(): string
    {
        $res = $this->actingAs($this->doctor)->post(route('v2.settings.efirma.unlock'), ['password' => self::PASS]);
        $res->assertSessionHasNoErrors();

        return $res->getCookie(config('signing.unlock_cookie'), false)->getValue();
    }

    private function consultationWithRx(array $groups = [null]): Consultation
    {
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id, 'consulted_at' => '2019-06-01 09:30:00']);
        foreach ($groups as $i => $g) {
            ConsultationPrescription::create(['consultation_id' => $c->id, 'medication' => "Medicamento {$i}", 'dosage' => '500 mg',
                'frequency' => 'cada 8 horas', 'duration' => '5 días', 'route' => 'Oral', 'controlled_group' => $g]);
        }

        return $c;
    }

    public function test_sube_la_efirma_valida_y_guarda_la_llave_cifrada(): void
    {
        $this->upload()->assertSessionHasNoErrors();

        $cert = SigningCertificate::sole();
        $this->assertSame('AAA010101AAA', $cert->subject_rfc);
        $this->assertSame('good', $cert->revocation_status);
        $this->assertStringNotContainsString(file_get_contents("{$this->fx}/FIEL_AAA010101AAA_private_key.key"), $cert->key_ciphertext);
        $this->assertSame(1, SigningEvent::where('event', 'uploaded')->count());
    }

    public function test_rechaza_csd_rfc_distinto_contraseña_y_revocada(): void
    {
        $this->upload(['cer' => UploadedFile::fake()->createWithContent('c.cer', file_get_contents("{$this->fx}/CSD01_AAA010101AAA_certificate.cer"))])
            ->assertSessionHasErrors('cer');
        $this->upload(['password' => 'otra'])->assertSessionHasErrors('key');

        $this->doctor->update(['rfc' => 'XAXX010101000']);
        $this->upload()->assertSessionHasErrors('cer');
        $this->doctor->update(['rfc' => 'AAA010101AAA']);

        $this->ocspResult = 'revoked';
        $this->upload()->assertSessionHasErrors('cer');

        config(['signing.verify_chain' => true]); // la AC de pruebas no es una AC de producción del SAT
        $this->ocspResult = 'good';
        $this->upload()->assertSessionHasErrors('cer');

        $this->assertSame(0, SigningCertificate::count());
    }

    public function test_receta_firmada_verificable_por_qr_sin_datos_clinicos(): void
    {
        $this->upload();
        $cookie = $this->unlock();
        $c = $this->consultationWithRx([null, 'IV']);

        $res = $this->withCredentials()->withUnencryptedCookie(config('signing.unlock_cookie'), $cookie)->actingAs($this->doctor)
            ->postJson(route('issued-documents.prescription', $c))->assertOk();
        $this->assertCount(2, $res->json('documents'), 'Un documento por grupo COFEPRIS');

        $doc = IssuedDocument::orderBy('folio')->first();
        $this->assertSame('R-000001', $doc->folio_display);
        $cert = SigningCertificate::sole();
        $this->assertSame(1, openssl_verify($doc->canonical_string, base64_decode($doc->signature), openssl_pkey_get_public($cert->certificatePem()), OPENSSL_ALGO_SHA256));
        $this->assertStringStartsWith(CanonicalJson::PREFIX, $doc->canonical_string);

        $page = $this->get('/v/'.$doc->verification_token)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $page->assertSee('Documento auténtico y vigente')->assertSee('Medicamento')->assertDontSee($this->patient->first_name.' '.$this->patient->paternal_last_name);

        // Sello público: huella, sello y certificado; la cadena (con datos del paciente) solo para el médico o el paciente.
        $this->app['auth']->guard('web')->logout();
        $public = $this->get('/v/'.$doc->verification_token.'/sello.txt')->assertOk()->assertSee($doc->signature)->assertSee($doc->content_sha256);
        $this->assertStringNotContainsString($doc->canonical_string, $public->getContent());
        $this->assertStringNotContainsString($this->patient->paternal_last_name, $public->getContent());
        $this->actingAs($this->doctor)->get('/v/'.$doc->verification_token.'/sello.txt')->assertOk()->assertSee($doc->canonical_string, false);
        $this->get('/v/abc')->assertNotFound();

        $this->actingAs($this->doctor)->get(route('issued-documents.pdf', $doc))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_sin_desbloquear_no_firma_y_fraccion_i_se_bloquea(): void
    {
        $this->upload();
        $c = $this->consultationWithRx([null]);
        $this->actingAs($this->doctor)->postJson(route('issued-documents.prescription', $c))->assertStatus(423);

        $cookie = $this->unlock();
        $this->withCredentials()->withUnencryptedCookie(config('signing.unlock_cookie'), $cookie)->actingAs($this->doctor)
            ->postJson(route('issued-documents.prescription', $this->consultationWithRx(['I'])))->assertStatus(422);
        $this->assertSame(0, IssuedDocument::count());
    }

    public function test_documento_inmutable_y_cancelacion_firmada(): void
    {
        $this->upload();
        $cookie = $this->unlock();
        $this->withCredentials()->withUnencryptedCookie(config('signing.unlock_cookie'), $cookie)->actingAs($this->doctor)
            ->postJson(route('issued-documents.prescription', $this->consultationWithRx()))->assertOk();
        $doc = IssuedDocument::sole();

        try {
            $doc->update(['snapshot' => '{}']);
            $this->fail('Debió impedir editar el documento firmado');
        } catch (LogicException) {
        }

        $this->withCredentials()->withUnencryptedCookie(config('signing.unlock_cookie'), $cookie)->actingAs($this->doctor)
            ->postJson(route('issued-documents.cancel', $doc), ['reason' => 'Dosis equivocada'])->assertOk();
        $this->assertTrue($doc->fresh()->isCancelled());
        $this->get('/v/'.$doc->verification_token)->assertSee('CANCELADO')->assertSee('Dosis equivocada');
    }

    public function test_ventana_ligada_al_navegador_y_contraseña_erronea_se_registra(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->upload();
        $this->actingAs($this->doctor)->post(route('v2.settings.efirma.unlock'), ['password' => 'mala'])->assertSessionHasErrors('password');
        $this->assertSame(1, SigningEvent::where('event', 'unlock_failed')->count());

        // Cookie alterada: no abre la ventana.
        $this->unlock();
        \Illuminate\Support\Facades\Notification::assertSentTo($this->doctor, \App\Notifications\SigningUnlockedNotification::class);
        $this->withCredentials()->withCookie(config('signing.unlock_cookie'), \App\Models\SigningUnlock::sole()->id.'.'.str_repeat('A', 43))->actingAs($this->doctor)
            ->postJson(route('issued-documents.prescription', $this->consultationWithRx()))->assertStatus(423);
    }

    public function test_medico_sin_el_programa_no_ve_la_efirma_y_otro_paciente_no_ve_el_pdf(): void
    {
        $legacy = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $legacy->assignRole('Médico');
        $this->actingAs($legacy)->get(route('v2.settings.efirma'))->assertForbidden();

        $this->upload();
        $cookie = $this->unlock();
        $this->withCredentials()->withUnencryptedCookie(config('signing.unlock_cookie'), $cookie)->actingAs($this->doctor)
            ->postJson(route('issued-documents.prescription', $this->consultationWithRx()))->assertOk();
        $doc = IssuedDocument::sole();

        $stranger = User::factory()->create();
        $stranger->assignRole('Paciente');
        $this->actingAs($stranger)->get(route('issued-documents.pdf', $doc))->assertNotFound();

        $owner = User::factory()->create();
        $owner->assignRole('Paciente');
        Patient::withoutGlobalScopes()->whereKey($this->patient->id)->update(['user_id' => $owner->id]);
        $this->actingAs($owner)->get(route('issued-documents.pdf', $doc))->assertOk();
    }
}
