<?php

namespace Tests\Feature\Security;

use App\Domain\AiProxy\DTOs\AiRequestDTO;
use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Exceptions\AiProviderException;
use App\Domain\AiProxy\Providers\AnthropicProvider;
use App\Domain\AiProxy\Providers\GeminiProvider;
use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Domain\Nutrition\Services\AiIngredientExtractorService;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\AiModel;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seguimiento de la revisión de seguridad 2026-11-25: el log de la app ya no lleva la sesión ni los tokens CSRF del
 * cierre de sesión, el correo ni el nombre de la organización al pedir SMAE Premium, ni el cuerpo de las respuestas de
 * error de los proveedores (Gemini, Anthropic, Google Healthcare), que pueden traer texto clínico. Un login con
 * credenciales equivocadas queda como aviso, sin traza ni lo tecleado. Datos ficticios.
 */
class RegistroSinDatosDeMasTest extends TestCase
{
    use RefreshDatabase;

    /** Texto que simula contenido clínico dentro del cuerpo de error de un proveedor. */
    private const MARCADOR = 'MARCADOR-CLINICO-FICTICIO';

    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    private array $registros = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        Role::findOrCreate('Médico', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        Event::listen(MessageLogged::class, function (MessageLogged $e) {
            $this->registros[] = ['level' => $e->level, 'message' => $e->message, 'context' => $e->context];
        });
    }

    private function bitacora(): string
    {
        return implode("\n", array_map(
            fn (array $r) => $r['level'].' '.$r['message'].' '.json_encode($r['context'], JSON_UNESCAPED_UNICODE),
            $this->registros,
        ));
    }

    /** @return array{level: string, message: string, context: array<string, mixed>} */
    private function registro(string $mensaje): array
    {
        foreach ($this->registros as $r) {
            if ($r['message'] === $mensaje) {
                return $r;
            }
        }
        $this->fail("No se registró «{$mensaje}». Registros: ".$this->bitacora());
    }

    private function medico(string $correo = 'medico-log2@example.test', string $clave = 'Clave-de-prueba-1'): User
    {
        $org = Organization::create(['name' => 'Consultorio Ficticio Uno', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $u = User::factory()->create(['email' => $correo, 'password' => Hash::make($clave), 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $org->id]);
        $u->assignRole('Médico');
        $u->organizations()->attach($org->id);

        return $u;
    }

    // 1a. Cierre de sesión

    public function test_el_cierre_de_sesion_no_escribe_la_sesion_ni_los_tokens_csrf(): void
    {
        $u = $this->medico();

        $this->actingAs($u)
            ->withSession(['_token' => 'token-sesion-ficticio'])
            ->withHeader('X-CSRF-TOKEN', 'token-cabecera-ficticio')
            ->post('/logout', ['_token' => 'token-entrada-ficticio'])
            ->assertRedirect('/v2/login');

        $this->assertGuest();
        $r = $this->registro('=== LOGOUT ATTEMPT ===');
        $this->assertSame(['user_id', 'ip', 'has_csrf_header', 'has_csrf_input'], array_keys($r['context']));
        $this->assertSame($u->id, $r['context']['user_id']);
        $this->assertTrue($r['context']['has_csrf_header']);
        foreach (['token-sesion-ficticio', 'token-cabecera-ficticio', 'token-entrada-ficticio'] as $token) {
            $this->assertStringNotContainsString($token, $this->bitacora());
        }
    }

    // 1b. Solicitud de SMAE Premium

    public function test_la_solicitud_de_smae_premium_no_escribe_el_correo_ni_el_nombre_de_la_organizacion(): void
    {
        $u = $this->medico('smae-log@example.test');
        // Como en producción (AppServiceProvider): smae_premium_requested_at no está en Organization::$fillable y el
        // update() lo descarta sin lanzar. Ese descarte es otro defecto (la fecha de la solicitud nunca se guarda) y
        // queda fuera de este cambio; aquí solo importa qué se escribe en el log.
        \Illuminate\Database\Eloquent\Model::preventSilentlyDiscardingAttributes(false);

        $this->actingAs($u)->post(route('settings.diets.smae-premium.request'))->assertRedirect();

        $r = $this->registro('SMAE Premium requested');
        $this->assertSame($u->current_organization_id, $r['context']['organization_id']);
        $this->assertSame($u->id, $r['context']['requested_by_user_id']);
        $this->assertStringNotContainsString('smae-log@example.test', $this->bitacora());
        $this->assertStringNotContainsString('Consultorio Ficticio Uno', $this->bitacora());
    }

    // 1c. Cuerpos de error de los proveedores

    private function aiModel(string $modelString): AiModel
    {
        $providerId = DB::table('ai_providers')->insertGetId([
            'slug' => 'proveedor-'.uniqid(), 'name' => 'Proveedor', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return AiModel::create([
            'ai_provider_id' => $providerId, 'slug' => 'modelo-'.uniqid(), 'model_string' => $modelString, 'display_name' => 'Modelo de prueba',
        ]);
    }

    private function peticion(AiModel $model): AiRequestDTO
    {
        return AiRequestDTO::simple($model->slug, 'Pregunta ficticia', AiFeature::DIAGNOSTICO);
    }

    public function test_el_error_de_gemini_no_deja_el_cuerpo_en_el_log_ni_en_la_excepcion(): void
    {
        Http::fake(['*' => Http::response(['error' => [
            'code' => 400, 'message' => 'Texto rechazado: '.self::MARCADOR, 'status' => 'INVALID_ARGUMENT',
        ]], 400)]);
        $model = $this->aiModel('gemini-ficticio');

        try {
            (new GeminiProvider('clave-falsa'))->complete($this->peticion($model));
            $this->fail('Se esperaba AiProviderException');
        } catch (AiProviderException $e) {
            $this->assertStringNotContainsString(self::MARCADOR, $e->getMessage());
            $this->assertStringContainsString('400', $e->getMessage());
        }

        $r = $this->registro('Gemini API error');
        $this->assertSame(400, $r['context']['status']);
        $this->assertSame('INVALID_ARGUMENT', $r['context']['error_type']);
        $this->assertStringNotContainsString(self::MARCADOR, $this->bitacora());
    }

    public function test_el_error_de_anthropic_no_deja_el_cuerpo_y_conserva_el_id_de_peticion(): void
    {
        Http::fake(['*' => Http::response([
            'type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => self::MARCADOR], 'request_id' => 'req_ficticio123',
        ], 529, ['request-id' => 'req_ficticio123'])]);
        $model = $this->aiModel('claude-ficticio');

        try {
            (new AnthropicProvider('clave-falsa'))->complete($this->peticion($model));
            $this->fail('Se esperaba AiProviderException');
        } catch (AiProviderException $e) {
            $this->assertStringNotContainsString(self::MARCADOR, $e->getMessage());
            $this->assertStringContainsString('529', $e->getMessage());
        }

        $r = $this->registro('Anthropic API error');
        $this->assertSame(529, $r['context']['status']);
        $this->assertSame('overloaded_error', $r['context']['error_type']);
        $this->assertSame('req_ficticio123', $r['context']['request_id']);
        $this->assertStringNotContainsString(self::MARCADOR, $this->bitacora());
    }

    public function test_el_extractor_de_ingredientes_no_deja_el_cuerpo_de_error_ni_la_respuesta_sin_texto(): void
    {
        config(['services.gemini.api_key' => 'clave-falsa']);
        Http::fakeSequence()
            ->push(['error' => ['code' => 500, 'message' => self::MARCADOR, 'status' => 'INTERNAL']], 500)
            ->push(['candidates' => [[
                'content' => ['parts' => [['functionCall' => ['name' => 'nota', 'args' => ['texto' => self::MARCADOR]]]]],
                'finishReason' => 'STOP',
            ]]], 200);

        try {
            app(AiIngredientExtractorService::class)->extract('Receta ficticia', null, null);
            $this->fail('Se esperaba la excepción del extractor');
        } catch (\Exception $e) {
            $this->assertStringNotContainsString(self::MARCADOR, $e->getMessage());
        }

        $this->assertSame(500, $this->registro('AiIngredientExtractor: modelo falló')['context']['status']);
        $this->assertSame('STOP', $this->registro('AiIngredientExtractor: respuesta vacía')['context']['finish_reason']);
        $this->assertStringNotContainsString(self::MARCADOR, $this->bitacora());
    }

    private function healthcare(): GoogleHealthcareService
    {
        config([
            'services.google_healthcare.project_id' => 'proyecto-ficticio',
            'services.google_healthcare.location' => 'region-ficticia',
            'services.google_healthcare.dataset' => 'dataset-ficticio',
            'services.google_healthcare.dicom_store' => 'store-ficticio',
            'services.google_healthcare.credentials_path' => null,
        ]);

        return new class extends GoogleHealthcareService
        {
            public function getAccessToken(): string
            {
                return 'token-ficticio';
            }
        };
    }

    public function test_el_error_de_google_healthcare_no_deja_el_cuerpo_en_el_log(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 403, 'message' => self::MARCADOR, 'status' => 'PERMISSION_DENIED']], 403)]);

        $this->assertSame([], $this->healthcare()->searchDicomStudies('ID-FICTICIO'));

        $r = $this->registro('GoogleHealthcare: Error en búsqueda DICOM');
        $this->assertSame(403, $r['context']['status']);
        $this->assertSame('PERMISSION_DENIED', $r['context']['error_type']);
        $this->assertStringNotContainsString(self::MARCADOR, $this->bitacora());
    }

    public function test_la_falla_de_stow_rs_no_lleva_el_cuerpo_en_la_excepcion(): void
    {
        $svc = $this->healthcare();
        config(['services.google_healthcare.write_enabled' => true]);
        Http::fake(['*' => Http::response(['error' => ['code' => 400, 'message' => self::MARCADOR, 'status' => 'INVALID_ARGUMENT']], 400)]);
        $archivo = tempnam(sys_get_temp_dir(), 'dcm');
        file_put_contents($archivo, 'no-es-dicom');

        try {
            $svc->uploadDicomInstance($archivo);
            $this->fail('Se esperaba la excepción de STOW-RS');
        } catch (\Exception $e) {
            $this->assertStringNotContainsString(self::MARCADOR, $e->getMessage());
            $this->assertStringContainsString('HTTP 400', $e->getMessage());
        } finally {
            @unlink($archivo);
        }
    }

    // 1d. Login con credenciales equivocadas

    public function test_credenciales_equivocadas_quedan_como_aviso_sin_traza_ni_lo_tecleado(): void
    {
        $this->medico('medico-clave@example.test');

        $this->post('/login', ['email' => 'medico-clave@example.test', 'password' => 'Clave-equivocada-1'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $r = $this->registro('Authentication failed');
        $this->assertSame('warning', $r['level']);
        $this->assertSame('correo', $r['context']['identifier_kind']);
        $this->assertSame('credenciales', $r['context']['reason']);
        $this->assertArrayHasKey('ip', $r['context']);
        $this->assertArrayNotHasKey('trace', $r['context']);
        $this->assertSame([], array_values(array_filter($this->registros, fn ($x) => $x['level'] === 'error')));
        $this->assertStringNotContainsString('medico-clave@example.test', $this->bitacora());
        $this->assertStringNotContainsString('Clave-equivocada-1', $this->bitacora());
    }

    public function test_una_falla_inesperada_del_login_sigue_como_error(): void
    {
        $this->medico('medico-falla@example.test');
        Event::listen(Attempting::class, fn () => throw new \RuntimeException('falla-ficticia-del-proveedor'));

        $this->post('/login', ['email' => 'medico-falla@example.test', 'password' => 'Clave-de-prueba-1'])
            ->assertStatus(500);

        $r = $this->registro('Authentication failed');
        $this->assertSame('error', $r['level']);
        $this->assertSame(\RuntimeException::class, $r['context']['exception']);
        $this->assertSame('correo', $r['context']['identifier_kind']);
        $this->assertStringNotContainsString('medico-falla@example.test', $this->bitacora());
        // El manejador de excepciones sigue reportando la excepción completa (mensaje y traza) como error.
        $reportada = array_filter($this->registros, fn ($x) => $x['level'] === 'error'
            && ($x['context']['exception'] ?? null) instanceof \RuntimeException);
        $this->assertCount(1, $reportada);
    }
}
