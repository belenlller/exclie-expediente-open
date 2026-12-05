<?php

namespace Tests\Feature\Compliance;

use App\Domain\Signing\Services\Nom151Stamper;
use App\Models\Consultation;
use App\Models\ConsultationOrder;
use App\Models\IssuedDocument;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * NOM-151: constancia RFC 3161 del PSC. Se usa una TSA de PRUEBA generada con openssl en cada corrida (sin red):
 * Http::fake responde como el PSC firmando la petición con esa TSA.
 */
class Nom151ConstanciaTest extends TestCase
{
    use EfirmaTestContext;
    use RefreshDatabase;

    private string $tsaDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEfirma();
        $this->tsaDir = sys_get_temp_dir().'/exclie-tsa-test-'.bin2hex(random_bytes(4));
        mkdir($this->tsaDir, 0700);
        $this->run_(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', "{$this->tsaDir}/tsa.key", '-out', "{$this->tsaDir}/tsa.crt",
            '-days', '30', '-subj', '/CN=TSA de prueba Exclie', '-addext', 'extendedKeyUsage=critical,timeStamping']);
        file_put_contents("{$this->tsaDir}/serial", "01\n");
        file_put_contents("{$this->tsaDir}/tsa.cnf", "[ tsa_config ]\nserial = {$this->tsaDir}/serial\nsigner_cert = {$this->tsaDir}/tsa.crt\n"
            ."signer_key = {$this->tsaDir}/tsa.key\nsigner_digest = sha256\ndefault_policy = 1.2.3.4.1\ndigests = sha256\n"
            ."accuracy = secs:1\ness_cert_id_chain = no\ness_cert_id_alg = sha256\n");
    }

    protected function tearDown(): void
    {
        // Si un test falla antes de limpiar queda el subdirectorio demo/; un unlink() sobre él lanzaba aquí, se saltaba
        // parent::tearDown() y la transacción abierta bloqueaba el resto de la suite (lock 1205 en roles, 2026-10-19).
        try {
            if ($this->tsaDir !== '') {
                (new Filesystem)->deleteDirectory($this->tsaDir);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function run_(array $cmd): string
    {
        $p = new Process($cmd);
        $p->mustRun();

        return $p->getOutput();
    }

    private function configurePsc(bool $withCa = true): void
    {
        config(['signing.nom151' => [
            'driver' => 'rfc3161', 'provider' => 'PSC de prueba', 'tsa_url' => 'https://psc.test/tsa',
            'auth_header' => 'Authorization: Bearer prueba', 'ca_file' => $withCa ? "{$this->tsaDir}/tsa.crt" : null, 'timeout' => 5,
        ]]);
    }

    private function enablePsc(bool $withCa = true): void
    {
        $this->configurePsc($withCa);
        Http::fake(['psc.test/*' => function (Request $request) {
            file_put_contents("{$this->tsaDir}/req.tsq", $request->body());
            $this->run_(['openssl', 'ts', '-reply', '-queryfile', "{$this->tsaDir}/req.tsq", '-config', "{$this->tsaDir}/tsa.cnf",
                '-section', 'tsa_config', '-out', "{$this->tsaDir}/resp.tsr"]);

            return Http::response(file_get_contents("{$this->tsaDir}/resp.tsr"), 200, ['Content-Type' => 'application/timestamp-reply']);
        }]);
    }

    private function issueOrder(): IssuedDocument
    {
        $cookie = $this->unlockEfirma();
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'created_by_user_id' => $this->doctor->id, 'consulted_at' => '2019-06-01 09:30:00']);
        ConsultationOrder::create(['consultation_id' => $c->id, 'type' => 'Laboratorio', 'content' => '<p>Biometría hemática</p>']);
        $this->signing($cookie)->postJson(route('issued-documents.study-order', $c))->assertOk();

        return IssuedDocument::sole();
    }

    public function test_al_firmar_se_obtiene_la_constancia_del_psc_y_se_muestra_en_la_verificacion(): void
    {
        $this->enablePsc();
        $doc = $this->issueOrder()->fresh();

        $this->assertSame(Nom151Stamper::STAMPED, $doc->nom151_status);
        $this->assertSame('PSC de prueba', $doc->nom151_provider);
        $this->assertNotNull($doc->nom151_at);
        $this->assertTrue(app(Nom151Stamper::class)->verify($doc));
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer prueba')
            && $r->hasHeader('Content-Type', 'application/timestamp-query'));

        $this->get('/v/'.$doc->verification_token)->assertOk()->assertSee('Constancia de conservación NOM-151: PSC de prueba');
        $this->get('/v/'.$doc->verification_token.'/constancia-nom151.tsr')->assertOk()
            ->assertHeader('Content-Type', 'application/timestamp-reply');
    }

    public function test_sin_ca_del_psc_verifica_que_la_constancia_ampare_este_documento(): void
    {
        $this->enablePsc(withCa: false);
        $doc = $this->issueOrder()->fresh();
        $stamper = app(Nom151Stamper::class);

        $this->assertTrue($stamper->verify($doc));
        // Una constancia de OTRO mensaje de datos no ampara a este documento.
        $other = clone $doc;
        $other->signature = 'otro-sello';
        $this->assertFalse($stamper->verify($other));
    }

    public function test_modo_demostracion_sella_con_la_tsa_de_exclie_y_lo_rotula_como_tal(): void
    {
        config(['signing.nom151.driver' => 'demo', 'signing.nom151.demo_dir' => "{$this->tsaDir}/demo"]);
        Http::fake();
        $this->artisan('exclie:nom151:demo-tsa')->assertSuccessful();
        $doc = $this->issueOrder()->fresh();

        Http::assertNothingSent();
        $this->assertSame(Nom151Stamper::STAMPED, $doc->nom151_status);
        $this->assertSame(Nom151Stamper::DEMO_PROVIDER, $doc->nom151_provider);
        $this->assertTrue(app(Nom151Stamper::class)->verify($doc));
        $this->get('/v/'.$doc->verification_token)->assertOk()->assertSee('demostración')
            ->assertSee('No es una constancia NOM-151')->assertDontSee('Constancia de conservación NOM-151');
        array_map('unlink', glob("{$this->tsaDir}/demo/*") ?: []);
        @rmdir("{$this->tsaDir}/demo");
    }

    public function test_demo_no_sella_documentos_de_medicos_sin_cumplimiento_2026(): void
    {
        config(['signing.nom151.driver' => 'demo', 'signing.nom151.demo_dir' => "{$this->tsaDir}/demo"]);
        $this->artisan('exclie:nom151:demo-tsa')->assertSuccessful();
        $doc = $this->issueOrder()->fresh();
        \App\Models\UserCustomization::where('user_id', $this->doctor->id)->update(['ux_overrides' => ['compliance_2026' => false]]);
        $doc->update(['nom151_status' => null, 'nom151_provider' => null, 'nom151_receipt' => null, 'nom151_at' => null]);

        $this->artisan('exclie:nom151:stamp')->expectsOutputToContain('0 documentos encolados')->assertSuccessful();
        $this->assertNull($doc->fresh()->nom151_status);
        array_map('unlink', glob("{$this->tsaDir}/demo/*") ?: []);
        @rmdir("{$this->tsaDir}/demo");
    }

    public function test_apagado_no_llama_al_psc_y_no_cambia_la_verificacion(): void
    {
        config(['signing.nom151.driver' => 'none']);
        Http::fake();
        $doc = $this->issueOrder()->fresh();

        $this->assertNull($doc->nom151_status);
        Http::assertNothingSent();
        $this->get('/v/'.$doc->verification_token)->assertOk()->assertDontSee('NOM-151');
        $this->get('/v/'.$doc->verification_token.'/constancia-nom151.tsr')->assertNotFound();
        $this->artisan('exclie:nom151:stamp')->expectsOutputToContain('sin PSC configurado')->assertSuccessful();
    }

    public function test_psc_caido_no_frena_la_firma_y_el_comando_reintenta_el_rezago(): void
    {
        $this->configurePsc();
        Http::fake(['psc.test/*' => Http::response('no disponible', 503)]);
        $doc = $this->issueOrder()->fresh();
        $this->assertSame(Nom151Stamper::FAILED, $doc->nom151_status, 'la firma se emite aunque el PSC falle');

        $this->swap(\Illuminate\Http\Client\Factory::class, new \Illuminate\Http\Client\Factory);
        Http::clearResolvedInstances();
        $this->enablePsc();
        $this->artisan('exclie:nom151:stamp')->expectsOutputToContain('1 documentos encolados')->assertSuccessful();
        $this->assertSame(Nom151Stamper::STAMPED, $doc->fresh()->nom151_status);
    }
}
