<?php

namespace Tests\Unit\Clinical\ClinicalMap;

use App\Domain\Clinical\Services\ClinicalMap\PrescriptionDurationParser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Lectura de la duración escrita en la receta: solo lo que se lee con seguridad se vuelve tramo.
 */
class PrescriptionDurationParserTest extends TestCase
{
    public static function legibles(): array
    {
        return [
            ['30 días', 30, 'day'],
            ['30 dias', 30, 'day'],
            ['30días.', 30, 'day'],
            ['7 d', 7, 'day'],
            ['por 7 días', 7, 'day'],
            ['x 10 días', 10, 'day'],
            ['x10 dias', 10, 'day'],
            ['durante 2 semanas', 14, 'week'],
            ['1 sem', 7, 'week'],
            ['3 meses', 90, 'month'],
            ['un mes', 30, 'month'],
            ['Una semana', 7, 'week'],
            ['quince días', 15, 'day'],
            ['1 año', 365, 'year'],
        ];
    }

    #[DataProvider('legibles')]
    public function test_lee_duraciones_simples(string $texto, int $dias, string $unidad): void
    {
        $d = (new PrescriptionDurationParser)->parse($texto);

        $this->assertNotNull($d, $texto);
        $this->assertSame($dias, $d['days']);
        $this->assertSame($unidad, $d['unit']);
    }

    public static function ilegibles(): array
    {
        return [
            [null], [''], ['   '], ['indefinido'], ['Hasta nueva indicación'], ['continuar'], ['PRN'],
            ['dosis única'], ['7 a 10 días'], ['7-10 días'], ['30 días y valorar'], ['1 caja'], ['0 días'],
            ['1.5 meses'], ['999 días'], ['3 años'], ['30'], ['días'], ['permanente'],
        ];
    }

    #[DataProvider('ilegibles')]
    public function test_lo_que_no_se_lee_con_seguridad_es_null(?string $texto): void
    {
        $this->assertNull((new PrescriptionDurationParser)->parse($texto));
    }

    public function test_fecha_de_fin_por_unidad_es_el_ultimo_dia(): void
    {
        $p = new PrescriptionDurationParser;

        $this->assertSame('2026-04-01', $p->endDate('2026-03-03', $p->parse('30 días')));
        $this->assertSame('2026-03-16', $p->endDate('2026-03-03', $p->parse('2 semanas')));
        $this->assertSame('2026-06-02', $p->endDate('2026-03-03', $p->parse('3 meses')));
        $this->assertSame('2026-03-03', $p->endDate('2026-03-03', $p->parse('1 día')));
        // Mes sin desborde: del 31 de enero a fines de febrero, no a marzo.
        $this->assertSame('2026-02-27', $p->endDate('2026-01-31', $p->parse('1 mes')));
    }
}
