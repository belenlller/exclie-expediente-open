<?php

namespace Tests\Unit\Clinical\ClinicalMap;

use App\Domain\Clinical\Services\ClinicalMap\ReferenceRangeFlag;
use App\Domain\Clinical\Services\PatientPanelService;
use ReflectionMethod;
use Tests\TestCase;

/**
 * El aviso «fuera de rango» del mapa lee el rango igual que el panel del paciente.
 */
class ReferenceRangeFlagTest extends TestCase
{
    private const CASOS = [
        [182.0, '70-100', 'alto'],
        [65.0, '70 - 100', 'bajo'],
        [85.0, '70–100', null],
        [5.6, '4,0 a 5,6', null],
        [5.7, '4,0 a 5,6', 'alto'],
        [150.0, '< 130', 'alto'],
        [120.0, 'menor a 130', null],
        [35.0, '> 40', 'bajo'],
        [45.0, 'mayor de 40', null],
        [10.0, 'negativo', null],
        [10.0, null, null],
        [10.0, '', null],
        [10.0, '100-70', null],
    ];

    public function test_lee_rangos_comunes(): void
    {
        $f = new ReferenceRangeFlag;
        foreach (self::CASOS as [$valor, $rango, $esperado]) {
            $this->assertSame($esperado, $f->flag($valor, $rango), "{$valor} contra «{$rango}»");
        }
    }

    /** Diferencia documentada (revisión del 28-nov, N-4): el panel lee el primer par de números; el mapa no afirma nada. */
    public function test_rango_compuesto_el_mapa_no_afirma_y_el_panel_si(): void
    {
        $panel = new ReflectionMethod(PatientPanelService::class, 'rangeFlag');
        $servicio = (new \ReflectionClass(PatientPanelService::class))->newInstanceWithoutConstructor();
        $f = new ReferenceRangeFlag;

        $this->assertSame('bajo', $panel->invoke($servicio, 95.0, 'Óptimo <100, Limítrofe 130-159, Alto 160-189'));
        $this->assertNull($f->flag(95.0, 'Óptimo <100, Limítrofe 130-159, Alto 160-189'));
        $this->assertNull($f->flag(12.8, 'Hombres 13.5-17.5 / Mujeres 12.0-15.5'));
    }

    /** En los rangos simples (los de CASOS), el mapa y el panel dicen lo mismo. */
    public function test_coincide_con_el_panel_del_paciente(): void
    {
        $panel = new ReflectionMethod(PatientPanelService::class, 'rangeFlag');
        $servicio = (new \ReflectionClass(PatientPanelService::class))->newInstanceWithoutConstructor();
        $f = new ReferenceRangeFlag;

        foreach (self::CASOS as [$valor, $rango]) {
            $this->assertSame($panel->invoke($servicio, $valor, $rango), $f->flag($valor, $rango), "{$valor} contra «{$rango}»");
        }
    }
}
