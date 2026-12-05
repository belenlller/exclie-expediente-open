<?php

namespace Tests\Feature\Privacy;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\FullRecordExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Interruptor de «Mi copia» (COPIA_COMPLETA_ACTIVA, apagado por omisión): apagada no aparece en el menú, la pantalla y
 * sus rutas responden 404 y la limpieza programada sigue corriendo; encendida, todo como siempre. Datos ficticios.
 */
class CopiaCompletaInterruptorTest extends TestCase
{
    use CopiaCompletaEscenario;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
    }

    protected function tearDown(): void
    {
        $this->limpiarEscenario();
        parent::tearDown();
    }

    public function test_viene_apagada_por_omision(): void
    {
        $config = require base_path('config/copia-completa.php');
        $this->assertFalse($config['enabled']);
    }

    public function test_apagada_no_hay_pantalla_ni_rutas_ni_menu_y_la_limpieza_sigue(): void
    {
        // Una copia lista de cuando estaba encendida.
        $this->pedirCopia($this->medicaA)->assertSessionHasNoErrors();
        $copia = $this->ultimaCopia($this->medicaA);
        $this->assertSame(FullRecordExport::STATUS_READY, $copia->status, (string) $copia->error);

        config(['copia-completa.enabled' => false]);

        $this->actingAs($this->medicaA)->get(route('v2.copia-completa.index'))->assertNotFound();
        $this->pedirCopia($this->medicaA)->assertNotFound();
        $this->actingAs($this->medicaA)->get(route('v2.copia-completa.download', $copia->uuid))->assertNotFound();
        $this->actingAs($this->medicaA)->delete(route('v2.copia-completa.destroy', $copia->uuid))->assertNotFound();
        $this->assertSame(1, FullRecordExport::query()->where('user_id', $this->medicaA->id)->count(), 'Apagada armó otra copia');

        // El menú lee esta bandera compartida.
        $this->assertFalse($this->banderaDelMenu());

        // La limpieza programada sigue: la copia caduca y se borra del servidor.
        $this->travel((int) config('copia-completa.link_ttl_hours') + 1)->hours();
        $this->artisan('exclie:copia-completa:purgar')->assertSuccessful();
        $this->assertSame(FullRecordExport::STATUS_EXPIRED, $copia->fresh()->status);
        $this->assertDirectoryDoesNotExist($copia->workDir());
    }

    public function test_encendida_todo_como_siempre(): void
    {
        config(['copia-completa.enabled' => true]);

        $this->actingAs($this->medicaA)->get(route('v2.copia-completa.index'))->assertOk();
        $this->assertTrue($this->banderaDelMenu());
        $this->pedirCopia($this->medicaA)->assertSessionHasNoErrors();
        $this->assertSame(FullRecordExport::STATUS_READY, $this->ultimaCopia($this->medicaA)->status);
    }

    /** La bandera que LayoutV2 lee para mostrar «Mi copia» en el menú (props compartidas de Inertia). */
    private function banderaDelMenu(): bool
    {
        $request = Request::create('/v2/dashboard');
        $request->setUserResolver(fn () => $this->medicaA);
        $request->setLaravelSession(app('session')->driver());

        return app(HandleInertiaRequests::class)->share($request)['copia_completa_activa'];
    }
}
