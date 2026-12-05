<?php

namespace Tests\Feature\Compliance;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Condiciones del Servicio (Fase 7): lo que prometen al usuario tiene que seguir siendo cierto en el código.
 */
class TerminosServicioTest extends TestCase
{
    public function test_condiciones_se_publican_con_encargado_ia_de_apoyo_y_cobros_recurrentes(): void
    {
        $this->get('/condiciones-del-servicio')
            ->assertOk()
            ->assertSee('Versión 2026-10-19')
            ->assertSee('encargado', false)
            ->assertSee('76 Bis')
            ->assertSee('al menos 5 días antes de cada', false)
            ->assertSee('cancelarlo de inmediato desde tu cuenta', false)
            ->assertSee('Hoy Exclie no tiene suscripciones ni cargos automáticos.', false)
            ->assertSee(url('/condiciones-del-servicio'), false);
    }

    /**
     * Las Condiciones dicen "hoy no hay suscripciones ni cargos automáticos". Si alguien agrega una suscripción de
     * Cashier o guarda la tarjeta para cobrar después, este test falla: antes de desplegar hay que implementar el
     * consentimiento expreso, el aviso 5 días antes de renovar y la cancelación inmediata (LFPC art. 76 Bis) y
     * actualizar la sección 8 de las Condiciones.
     */
    public function test_no_hay_cobros_recurrentes_sin_actualizar_las_condiciones(): void
    {
        $patrones = ['->newSubscription(', 'setup_future_usage', "'off_session'", "'mode' => 'subscription'"];
        $hallazgos = [];

        foreach (Finder::create()->files()->name('*.php')->in(app_path()) as $archivo) {
            $codigo = $archivo->getContents();
            foreach ($patrones as $patron) {
                if (str_contains($codigo, $patron)) {
                    $hallazgos[] = $archivo->getRelativePathname().' → '.$patron;
                }
            }
        }

        $this->assertSame([], $hallazgos, 'Hay cobros recurrentes o tarjetas guardadas: implementar LFPC 76 Bis y actualizar las Condiciones.');
    }
}
