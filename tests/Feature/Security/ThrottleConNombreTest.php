<?php

namespace Tests\Feature\Security;

use App\Domain\Clinical\Actions\CreateQuestionnaireInvitationAction;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\QuestionnaireDemoInstrumentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\Feature\Compliance\EfirmaTestContext;
use Tests\TestCase;
use Throwable;

/**
 * Cada throttle de ruta lleva un prefijo propio en su tercer parámetro (`throttle:5,1,app-login`). Sin él,
 * ThrottleRequests arma la llave solo con el usuario o con dominio e IP, y todas las rutas comparten un contador
 * cuya vigencia fija la primera que suma (ThrottleContadorCompartidoTest). 2026-11-25. Datos ficticios, sin red.
 */
class ThrottleConNombreTest extends TestCase
{
    use EfirmaTestContext;
    use RefreshDatabase;

    /**
     * Prefijos que varias rutas comparten a propósito, con la lista exacta de rutas que lo usan. Si una ruta nueva
     * entra a uno de estos grupos, o quieres que dos rutas compartan contador, decide si de verdad son la misma acción
     * y anótalo aquí.
     */
    private const COMPARTIDOS = [
        // Emitir documentos firmados con e.firma distintos de la receta: un solo grupo en routes/c26/firma.php.
        'firmar-documento' => [
            'issued-documents.biosignal', 'issued-documents.consultation-note', 'issued-documents.narrative',
            'issued-documents.radiology', 'issued-documents.study-order',
        ],
        // Doctor virtual: la misma pregunta a la IA (VirtualDoctorAiService::ask) desde el paciente o desde la consulta.
        'doctor-virtual' => ['clinical.consultations.virtual-doctor', 'clinical.patients.virtual-doctor'],
        // Activación del portal: ver el formulario y enviarlo, con el mismo enlace firmado (un solo grupo).
        'portal-activar' => ['portal.activate', 'portal.activate.store'],
        // Verificación pública de un documento firmado (QR): las cuatro vistas del mismo token (un solo grupo).
        'verificar-documento' => ['verify.document', 'verify.document.cert', 'verify.document.nom151', 'verify.document.seal'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('Paciente', 'web');
    }

    public function test_todo_throttle_de_ruta_tiene_prefijo_y_solo_se_comparte_a_proposito(): void
    {
        $router = app('router');
        $sinPrefijo = [];
        $malNombrados = [];
        $porPrefijo = [];
        $revisados = 0;

        foreach (Route::getRoutes() as $ruta) {
            $id = $ruta->getName() ?? implode('|', $ruta->methods()).' '.$ruta->uri();
            foreach ($this->middlewareResuelto($router, $ruta) as $middleware) {
                $parametros = $this->parametrosDeThrottle($middleware);
                if ($parametros === null) {
                    continue;
                }
                $revisados++;

                // Limitador con nombre (RateLimiter::for): su llave ya lleva el nombre del limitador.
                if (count($parametros) === 1 && RateLimiter::limiter($parametros[0]) !== null) {
                    continue;
                }

                $prefijo = trim($parametros[2] ?? '');
                if ($prefijo === '') {
                    $sinPrefijo[] = "{$id} ({$middleware})";

                    continue;
                }
                if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $prefijo)) {
                    $malNombrados[] = "{$id} ({$prefijo})";
                }
                $porPrefijo[$prefijo][] = $id;
            }
        }

        $this->assertGreaterThan(0, $revisados, 'No se encontró ninguna ruta con throttle: la prueba no revisó nada.');

        $compartidos = [];
        foreach ($porPrefijo as $prefijo => $ids) {
            $ids = array_values(array_unique($ids));
            sort($ids);
            if (count($ids) > 1) {
                $compartidos[$prefijo] = $ids;
            }
        }
        $esperados = array_map(function (array $ids) {
            sort($ids);

            return $ids;
        }, self::COMPARTIDOS);
        ksort($compartidos);
        ksort($esperados);

        // Una sola aserción para que el fallo muestre todos los problemas a la vez.
        $this->assertSame(
            ['sin prefijo' => [], 'prefijo mal formado' => [], 'prefijos compartidos' => $esperados],
            ['sin prefijo' => $sinPrefijo, 'prefijo mal formado' => $malNombrados, 'prefijos compartidos' => $compartidos],
            'Todo throttle de ruta lleva prefijo propio (minúsculas, dígitos y guiones); solo comparten prefijo las rutas '
            .'anotadas en COMPARTIDOS, con esa lista exacta.'
        );
    }

    public function test_el_login_de_la_app_sigue_en_5_por_minuto(): void
    {
        $org = Organization::factory()->create();
        $usuario = User::factory()->create([
            'email' => 'app.ficticia@example.test', 'password' => bcrypt('Clave-Ficticia-1'),
            'is_active' => true, 'password_changed_at' => now(),
        ]);
        $usuario->assignRole('Paciente');
        Patient::factory()->create(['organization_id' => $org->id, 'user_id' => $usuario->id]);
        $login = fn () => $this->postJson('/api/patient/login', [
            'email' => 'app.ficticia@example.test', 'password' => 'Clave-Ficticia-1', 'device_name' => 'Equipo de prueba',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $login()->assertOk();
        }
        $login()->assertStatus(429);

        $this->travel(61)->seconds();
        $login()->assertOk();
    }

    public function test_el_borrador_del_cuestionario_publico_sigue_en_60_por_minuto(): void
    {
        $this->seed(QuestionnaireDemoInstrumentSeeder::class);
        $org = Organization::factory()->create();
        $medico = User::factory()->create(['current_organization_id' => $org->id]);
        $menor = Patient::factory()->create(['organization_id' => $org->id, 'birth_state_id' => null, 'birth_date' => '2018-01-01']);
        $invitacion = app(CreateQuestionnaireInvitationAction::class)->execute($menor, 'demo_adaptativo', 5, $medico);
        $borrador = fn () => $this->postJson("/q/{$invitacion->token}/draft", [
            'responses' => ['REC' => [3 => 2]],
            'informant_name' => 'Informante Ficticio',
        ]);

        for ($i = 1; $i <= 60; $i++) {
            $borrador()->assertOk();
        }
        $borrador()->assertStatus(429);

        $this->travel(61)->seconds();
        $borrador()->assertOk();
    }

    public function test_la_efirma_sigue_en_10_desbloqueos_por_minuto_y_10_subidas_por_hora(): void
    {
        $this->setUpEfirma();
        $inicio = now()->copy();
        $this->uploadEfirma(); // subida 1 de 10 en la hora

        $desbloquear = fn () => $this->actingAs($this->doctor)
            ->postJson(route('v2.settings.efirma.unlock'), ['password' => '12345678a']);
        for ($i = 1; $i <= 10; $i++) {
            $desbloquear()->assertOk()->assertJson(['unlocked' => true]);
        }
        $desbloquear()->assertStatus(429);
        $this->travelTo($inicio->copy()->addSeconds(61));
        $desbloquear()->assertOk();

        // Subidas: 9 más completan las 10 de la hora; la 11 da 429 y sigue cerrada a los 59 minutos.
        for ($i = 2; $i <= 10; $i++) {
            $this->assertNotSame(429, $this->subirEfirmaConClaveEquivocada()->status(), "La subida {$i} de 10 no debe dar 429.");
        }
        $this->subirEfirmaConClaveEquivocada()->assertStatus(429);
        $this->travelTo($inicio->copy()->addMinutes(59));
        $this->subirEfirmaConClaveEquivocada()->assertStatus(429);
        $this->travelTo($inicio->copy()->addMinutes(61));
        $this->assertNotSame(429, $this->subirEfirmaConClaveEquivocada()->status(), 'Pasada la hora, la subida vuelve a abrirse.');
    }

    /** Middleware de la ruta con alias resueltos y exclusiones aplicadas, como lo arma el router al despachar. */
    private function middlewareResuelto($router, Ruta $ruta): array
    {
        try {
            return $router->gatherRouteMiddleware($ruta);
        } catch (Throwable) {
            // Algún controlador no se puede construir en pruebas (p. ej. sin Vertex configurado): se revisa el middleware
            // declarado en routes/, que es donde viven todos los throttle de este repo.
            return $router->resolveMiddleware($ruta->middleware(), $ruta->excludedMiddleware());
        }
    }

    /** Parámetros de un middleware de throttle (vacío si no trae), o null si el middleware no es de throttle. */
    private function parametrosDeThrottle(mixed $middleware): ?array
    {
        if (! is_string($middleware) || ! str_starts_with($middleware, ThrottleRequests::class)) {
            return null;
        }
        $partes = explode(':', $middleware, 2);

        return isset($partes[1]) && $partes[1] !== '' ? explode(',', $partes[1]) : [];
    }

    private function subirEfirmaConClaveEquivocada()
    {
        return $this->actingAs($this->doctor)->postJson(route('v2.settings.efirma.store'), [
            'cer' => UploadedFile::fake()->createWithContent('e.cer', file_get_contents("{$this->fx}/FIEL_AAA010101AAA_certificate.cer")),
            'key' => UploadedFile::fake()->createWithContent('e.key', file_get_contents("{$this->fx}/FIEL_AAA010101AAA_private_key.key")),
            'password' => 'clave-equivocada',
            'acepta_custodia' => '1',
        ]);
    }
}
