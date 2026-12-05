<?php

namespace Tests\Unit;

use App\Domain\Clinical\Services\Printing\HelveticaMetrics;
use App\Domain\Clinical\Services\Printing\OverlayPrintLayout;
use App\Models\PrescriptionTemplate;
use Tests\TestCase;

/**
 * Hojas pre-impresas: el texto NUNCA puede salir de la caja de su campo, porque encima hay
 * diseño impreso (logos, pies, casillas de laboratorio).
 */
class OverlayPrintLayoutTest extends TestCase
{
    private function template(array $layout): PrescriptionTemplate
    {
        return new PrescriptionTemplate([
            'name' => 'test', 'type' => 'prescription', 'layout_data' => $layout,
            'paper_width_pt' => 612, 'paper_height_pt' => 396,
        ]);
    }

    private function items(int $n, string $detail = 'una tableta cada ocho horas por siete días con alimentos'): array
    {
        return array_map(fn ($i) => [["MEDICAMENTO $i 500 MG", true], [$detail, false]], range(1, $n));
    }

    public function test_cada_renglon_queda_dentro_de_su_caja(): void
    {
        $layout = [
            'patient_name' => ['x' => 82, 'y' => 118, 'width' => 120, 'fontSize' => 11],
            'prescriptions' => ['x' => 40, 'y' => 146, 'width' => 200, 'height' => 100, 'fontSize' => 11],
        ];
        $pages = (new OverlayPrintLayout)->pages($this->template($layout), [
            'patient_name' => 'UN NOMBRE MUY LARGO QUE NO CABE EN LA LINEA DEL PACIENTE',
            'prescriptions' => $this->items(6, str_repeat('indicación larga ', 8)),
        ]);

        foreach ($pages as $lines) {
            foreach ($lines as $ln) {
                $key = $ln['x'] === 82.0 ? 'patient_name' : 'prescriptions';
                $box = $layout[$key];
                $boxBottom = $box['y'] + ($box['height'] ?? $box['fontSize'] * 1.2);
                $this->assertLessThanOrEqual($box['width'] + 0.01, HelveticaMetrics::textWidth($ln['text'], $ln['fontSize'], $ln['bold']), "Ancho excedido: {$ln['text']}");
                $this->assertGreaterThanOrEqual($box['y'] - 0.01, $ln['y']);
                $this->assertLessThanOrEqual($boxBottom + 0.01, $ln['y'] + $ln['height'], "Renglón fuera de la caja: {$ln['text']}");
            }
        }
    }

    public function test_lista_larga_pagina_y_repite_los_datos_fijos(): void
    {
        $layout = [
            'patient_name' => ['x' => 82, 'y' => 118, 'width' => 300, 'fontSize' => 11],
            'current_date' => ['x' => 464, 'y' => 118, 'width' => 117, 'fontSize' => 11],
            'prescriptions' => ['x' => 40, 'y' => 146, 'width' => 520, 'height' => 184, 'fontSize' => 11],
        ];
        $pages = (new OverlayPrintLayout)->pages($this->template($layout), [
            'patient_name' => 'PACIENTE PRUEBA', 'current_date' => '02/10/2026', 'prescriptions' => $this->items(9),
        ]);

        $this->assertGreaterThan(1, count($pages));
        foreach ($pages as $lines) {
            $texts = array_column($lines, 'text');
            $this->assertContains('PACIENTE PRUEBA', $texts);
            $this->assertContains('02/10/2026', $texts);
        }
        // Ningún medicamento se pierde ni se duplica entre hojas.
        $meds = array_filter(array_merge(...array_map(fn ($l) => array_column($l, 'text'), $pages)), fn ($t) => str_starts_with($t, 'MEDICAMENTO'));
        $this->assertCount(9, $meds);
        $this->assertCount(9, array_unique($meds));
    }

    public function test_un_medicamento_no_se_parte_entre_hojas(): void
    {
        $layout = ['prescriptions' => ['x' => 40, 'y' => 146, 'width' => 520, 'height' => 184, 'fontSize' => 11]];
        $pages = (new OverlayPrintLayout)->pages($this->template($layout), ['prescriptions' => $this->items(9)]);

        foreach ($pages as $lines) {
            $last = end($lines);
            $this->assertFalse(str_starts_with($last['text'], 'MEDICAMENTO'), 'Una hoja termina con el nombre del medicamento y su indicación queda en la siguiente');
        }
    }

    public function test_renglones_fijos_de_formato_de_laboratorio(): void
    {
        $rows = [251.2, 274.2, 296.6, 319.5, 342.1, 362.0];
        $layout = ['studies_list' => ['x' => 42, 'y' => 251.2, 'width' => 540, 'fontSize' => 9, 'rows' => $rows]];
        $studies = array_map(fn ($i) => [["Estudio $i", false]], range(1, 8));
        $pages = (new OverlayPrintLayout)->pages($this->template($layout), ['studies_list' => $studies]);

        $this->assertCount(2, $pages);
        $this->assertSame($rows, array_column($pages[0], 'y'));
        $this->assertSame([251.2, 274.2], array_column($pages[1], 'y'));
    }

    public function test_campo_simple_que_no_cabe_se_recorta_con_puntos_suspensivos(): void
    {
        $layout = ['patient_name' => ['x' => 0, 'y' => 0, 'width' => 80, 'fontSize' => 11]];
        $pages = (new OverlayPrintLayout)->pages($this->template($layout), ['patient_name' => 'MARÍA GUADALUPE HERNÁNDEZ DE LA O']);

        $this->assertCount(1, $pages[0]);
        $this->assertStringEndsWith('…', $pages[0][0]['text']);
    }

    public function test_campo_estatico_imprime_su_texto(): void
    {
        $layout = ['static_institucion' => ['x' => 110, 'y' => 132, 'width' => 337, 'fontSize' => 9, 'text' => 'Clínica Chihuahua']];
        $pages = (new OverlayPrintLayout)->pages($this->template($layout), []);

        $this->assertSame('Clínica Chihuahua', $pages[0][0]['text']);
    }

    public function test_sin_datos_genera_una_hoja(): void
    {
        $layout = ['prescriptions' => ['x' => 40, 'y' => 146, 'width' => 520, 'height' => 184]];
        $this->assertCount(1, (new OverlayPrintLayout)->pages($this->template($layout), ['prescriptions' => []]));
    }
}
