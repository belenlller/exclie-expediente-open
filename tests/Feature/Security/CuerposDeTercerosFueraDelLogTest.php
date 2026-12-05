<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Services\DermatomeFigureService;
use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Domain\Clinical\Services\InformesAseguradoraService;
use App\Domain\Clinical\Services\MedGemmaRadiologyService;
use App\Domain\Clinical\Services\RadiologyComboSynthesisService;
use App\Domain\Nutrition\Services\AiIngredientExtractorService;
use App\Domain\Nutrition\Services\GoogleImagenService;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Events\StatementPrepared;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seguimiento 2 de la revisión de seguridad (2026-11-25): los cuerpos de error de los proveedores (Vertex, Gemini,
 * Google Healthcare) pueden repetir texto clínico de la petición; ya no van completos ni recortados al log, ni al
 * navegador (MedGemma → RadiologyReportController::generate; FHIR → ImagingController::syncPatientToFhir). Queda el
 * resumen de ProviderErrorSummary (código HTTP, tipo de error, id de petición). La QueryException del login ya no lleva
 * lo tecleado en el mensaje que registra el manejador, pero conserva el SQLSTATE, la conexión y el SQL. Datos ficticios.
 */
class CuerposDeTercerosFueraDelLogTest extends TestCase
{
    use RefreshDatabase;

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
        return implode("\n", array_map(function (array $r) {
            $contexto = $r['context'];
            if (($contexto['exception'] ?? null) instanceof \Throwable) {
                $e = $contexto['exception'];
                $contexto['exception'] = get_class($e).': '.$e->getMessage()
                    .($e->getPrevious() ? ' | previa: '.$e->getPrevious()->getMessage() : '');
            }

            return $r['level'].' '.$r['message'].' '.json_encode($contexto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $this->registros));
    }

    private function errorConMarcador(int $status, string $tipo = 'INTERNAL'): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response(['error' => ['code' => $status, 'message' => 'Paciente '.self::MARCADOR, 'status' => $tipo]], $status);
    }

    private function sinMarcadorEnLog(): void
    {
        $this->assertNotSame([], $this->registros, 'se esperaba al menos un registro');
        $this->assertStringNotContainsString(self::MARCADOR, $this->bitacora());
    }

    // MedGemma: al log y al navegador (MedGemmaReportResult → RadiologyGenerationException → 503 con el mensaje).

    public function test_el_error_de_medgemma_no_lleva_el_cuerpo_al_log_ni_al_mensaje_del_medico(): void
    {
        config(['services.medgemma.enabled' => true, 'services.medgemma.mock_enabled' => false,
            'services.medgemma.project_id' => 'proyecto-ficticio', 'services.medgemma.endpoint_id' => 'endpoint-ficticio']);
        Http::fake(['*' => $this->errorConMarcador(500)]);
        $imagen = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($imagen, 'no-es-png');

        try {
            $r = (new MedGemmaRadiologyService(fn () => 'token-ficticio'))->generateReport('CR', [$imagen], 'torax', null, '40', 'F');
        } finally {
            @unlink($imagen);
        }

        $this->assertFalse($r->success);
        $this->assertStringNotContainsString(self::MARCADOR, (string) $r->error);
        $this->assertStringContainsString('HTTP 500 (INTERNAL)', (string) $r->error);
        $this->sinMarcadorEnLog();
    }

    private function healthcare(): GoogleHealthcareService
    {
        config([
            'services.google_healthcare.project_id' => 'proyecto-ficticio',
            'services.google_healthcare.location' => 'region-ficticia',
            'services.google_healthcare.dataset' => 'dataset-ficticio',
            'services.google_healthcare.dicom_store' => 'store-ficticio',
            'services.google_healthcare.credentials_path' => null,
            'services.google_healthcare.write_enabled' => true,
        ]);

        return new class extends GoogleHealthcareService
        {
            public function getAccessToken(): string
            {
                return 'token-ficticio';
            }
        };
    }

    private function paciente(): Patient
    {
        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);

        return Patient::factory()->create(['organization_id' => $org->id]);
    }

    public function test_la_sincronizacion_fhir_no_devuelve_el_cuerpo_de_error_al_navegador(): void
    {
        $paciente = $this->paciente();
        Http::fake([
            '*/fhir/Patient?*' => Http::response(['resourceType' => 'Bundle', 'entry' => []], 200),
            '*/fhir/Patient' => Http::response(['resourceType' => 'OperationOutcome',
                'issue' => [['code' => 'invalid', 'diagnostics' => self::MARCADOR]]], 400),
        ]);

        $r = $this->healthcare()->syncPatientToFhir($paciente);

        $this->assertFalse($r['success']);
        $this->assertStringNotContainsString(self::MARCADOR, json_encode($r));
        $this->assertStringContainsString('HTTP 400', $r['error']);
    }

    public function test_la_actualizacion_fhir_fallida_no_devuelve_el_cuerpo(): void
    {
        $paciente = $this->paciente();
        Http::fake([
            '*/fhir/Patient?*' => Http::response(['resourceType' => 'Bundle', 'entry' => [['resource' => ['id' => 'fhir-ficticio']]]], 200),
            '*/fhir/Patient/fhir-ficticio' => Http::response(['resourceType' => 'OperationOutcome',
                'issue' => [['code' => 'conflict', 'diagnostics' => self::MARCADOR]]], 409),
        ]);

        $r = $this->healthcare()->syncPatientToFhir($paciente);

        $this->assertFalse($r['success']);
        $this->assertStringNotContainsString(self::MARCADOR, json_encode($r));
        $this->assertStringContainsString('HTTP 409', $r['error'] ?? '');
    }

    public function test_el_extractor_de_ingredientes_no_deja_la_respuesta_que_no_es_json(): void
    {
        config(['services.gemini.api_key' => 'clave-falsa']);
        Http::fake(['*' => Http::response(['candidates' => [[
            'content' => ['parts' => [['text' => 'Respuesta que no es JSON '.self::MARCADOR]]], 'finishReason' => 'STOP',
        ]]], 200)]);

        try {
            app(AiIngredientExtractorService::class)->extract('Receta ficticia', null, null);
        } catch (\Throwable) {
            // Sin JSON válido el extractor termina en excepción; aquí importa el log.
        }

        $this->assertNotNull(collect($this->registros)->firstWhere('message', 'AiIngredientExtractor: JSON inválido'));
        $this->sinMarcadorEnLog();
    }

    private function vertexAnthropicListo(): void
    {
        config(['ai.providers.vertex-anthropic.project' => 'proyecto-ficticio']);
        Cache::put('residente.vertex_token', 'token-ficticio', 600);
        Cache::put('residente.vertex_anthropic_ok', true, 600);
    }

    public function test_el_informe_de_aseguradora_no_deja_el_cuerpo_de_opus(): void
    {
        $this->vertexAnthropicListo();
        Http::fake(['*' => $this->errorConMarcador(500, 'api_error')]);

        try {
            app(InformesAseguradoraService::class)->fillWithOpus(['paciente' => ['edad' => 40]], 'AXA');
        } catch (\Throwable) {
            // El respaldo con Gemini no tiene red en pruebas; aquí importa el log del fallo de Opus.
        }

        $r = collect($this->registros)->firstWhere('message', 'InformesAseguradora: Opus falló, uso Gemini');
        $this->assertSame(500, $r['context']['status'] ?? null);
        $this->sinMarcadorEnLog();
    }

    public function test_la_sintesis_combinada_de_radiologia_no_deja_el_cuerpo(): void
    {
        $this->vertexAnthropicListo();
        Http::fake(['*' => $this->errorConMarcador(500, 'api_error')]);

        try {
            app(RadiologyComboSynthesisService::class)->synthesize($this->paciente(), collect(), null);
            $this->fail('Se esperaba la excepción de la síntesis');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString(self::MARCADOR, $e->getMessage());
        }

        $this->assertSame(500, collect($this->registros)->firstWhere('message', 'RadiologyComboSynthesis: Vertex falló')['context']['status'] ?? null);
        $this->sinMarcadorEnLog();
    }

    public function test_las_figuras_de_dermatomas_y_las_fotos_de_recetas_no_dejan_el_cuerpo(): void
    {
        config(['services.gemini.api_key' => 'clave-falsa', 'services.google.api_key' => 'clave-falsa']);
        Http::fake(['*' => $this->errorConMarcador(400, 'INVALID_ARGUMENT')]);

        $this->assertNull((new DermatomeFigureService)->renderFromSilhouette('png-ficticio', 'adulto', 'frente', 1));
        $this->assertNull((new GoogleImagenService)->generateImage('Receta ficticia', ['ingrediente']));

        $this->assertSame('INVALID_ARGUMENT', collect($this->registros)->firstWhere('message', 'DermatomeFigureService: HTTP error')['context']['error_type'] ?? null);
        $this->assertSame('INVALID_ARGUMENT', collect($this->registros)->firstWhere('message', 'GoogleImagenService: HTTP error')['context']['error_type'] ?? null);
        $this->sinMarcadorEnLog();
    }

    // QueryException durante el login: el manejador de excepciones registraba el SQL con lo tecleado.

    private function falloDeBaseEn(string $columna): void
    {
        Event::listen(StatementPrepared::class, function (StatementPrepared $e) use ($columna) {
            if (str_contains($e->statement->queryString, 'from `users`') && str_contains($e->statement->queryString, "`{$columna}` = ?")) {
                throw new \PDOException('SQLSTATE[HY000]: General error: 1030 Got error 1 from storage engine (ficticio)');
            }
        });
    }

    /** @return QueryException la que reportó el manejador */
    private function queryExceptionReportada(): QueryException
    {
        $reportadas = array_values(array_filter($this->registros, fn ($x) => $x['level'] === 'error'
            && ($x['context']['exception'] ?? null) instanceof QueryException));
        $this->assertCount(1, $reportadas, 'el manejador sigue reportando la falla como error');

        return $reportadas[0]['context']['exception'];
    }

    public function test_la_falla_de_base_en_el_login_por_correo_no_registra_el_correo(): void
    {
        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        User::factory()->create(['email' => 'login-bd@example.test', 'password' => Hash::make('Clave-de-prueba-1'), 'current_organization_id' => $org->id]);
        $this->falloDeBaseEn('email');

        $this->post('/login', ['email' => 'login-bd@example.test', 'password' => 'Clave-de-prueba-1'])->assertStatus(500);

        $e = $this->queryExceptionReportada();
        $this->assertStringContainsString('SQLSTATE[HY000]: General error: 1030', $e->getMessage(), 'conserva el error');
        $this->assertStringContainsString('where `email` = ?', $e->getMessage(), 'conserva el SQL, sin el valor');
        $this->assertSame([], $e->getBindings());
        $this->assertStringNotContainsString('login-bd@example.test', $this->bitacora());
    }

    public function test_la_falla_de_base_en_el_login_por_usuario_legado_no_registra_el_usuario(): void
    {
        $this->falloDeBaseEn('legacy_username');

        $this->post('/login', ['email' => 'usuario.legado.bd', 'password' => 'Clave-de-prueba-1'])->assertStatus(500);

        $e = $this->queryExceptionReportada();
        $this->assertStringContainsString('where `legacy_username` = ?', $e->getMessage());
        $this->assertStringNotContainsString('usuario.legado.bd', $this->bitacora());
    }
}
