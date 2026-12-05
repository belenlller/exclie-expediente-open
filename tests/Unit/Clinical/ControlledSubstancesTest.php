<?php

namespace Tests\Unit\Clinical;

use App\Domain\Clinical\Services\ControlledSubstances;
use App\Models\ConsultationPrescription;
use Tests\TestCase;

/**
 * Sustancias del decreto DOF 15-ene-2026 (art. 245 LGS, transitorio segundo, vigentes desde el 14-jul-2026): se
 * reconocen en el texto del medicamento, se propone su grupo de receta y se arma la leyenda impresa.
 */
class ControlledSubstancesTest extends TestCase
{
    public function test_el_archivo_trae_las_diez_sustancias_del_transitorio_con_su_fraccion(): void
    {
        $porClave = collect(ControlledSubstances::all())->keyBy('clave');

        $this->assertSame(
            ['tramadol', 'anfebutamona', 'catina', 'dihidroergocristina', 'nicergolina', 'norpseudoefedrina', 'pseudoefedrina', 'ghb', 'benzquinamida', 'gbl'],
            $porClave->keys()->all(),
        );
        // Fracción del art. 245 en la que quedó cada una (decreto DOF 15-ene-2026).
        foreach (['catina', 'dihidroergocristina', 'nicergolina', 'norpseudoefedrina', 'pseudoefedrina'] as $c) {
            $this->assertSame('II', $porClave[$c]['fraccion_245'], $c);
        }
        $this->assertSame('III', $porClave['tramadol']['fraccion_245']);
        $this->assertSame('III', $porClave['anfebutamona']['fraccion_245']);
        foreach (['ghb', 'benzquinamida', 'gbl'] as $c) {
            $this->assertSame('IV', $porClave[$c]['fraccion_245'], $c);
        }
        // Textos para terceros: sin rayas largas.
        foreach ($porClave as $s) {
            $this->assertStringNotContainsString('—', $s['leyenda'].$s['regla_corta']);
        }
    }

    public function test_el_tramadol_se_reconoce_en_cualquier_forma_de_escribirlo_y_propone_el_grupo_iii(): void
    {
        foreach (['Tramadol 50 mg cápsulas', 'TRAMADOL/PARACETAMOL 37.5/325', 'tramadol, clorhidrato', 'Paracetamol + Tramadol'] as $texto) {
            $this->assertSame('III', ControlledSubstances::proposedGroup($texto), $texto);
        }
    }

    /**
     * Revisión del 28-nov-2026, punto 4: solo el tramadol propone grupo. Para las otras nueve no se propone ni se aplica
     * grupo (una propuesta al grupo I bloquearía la receta con e.firma; hay recetas históricas de nicergolina y
     * bupropión): solo se avisa. Qué grupo proponerles lo decide el dueño.
     */
    public function test_solo_el_tramadol_propone_grupo(): void
    {
        foreach (['Bupropión 150 mg', 'Loratadina / Pseudoefedrina', 'Nicergolina 30 mg', 'Oxibato de sodio'] as $texto) {
            $this->assertNotSame([], ControlledSubstances::detect($texto), $texto);
            $this->assertNull(ControlledSubstances::proposedGroup($texto), $texto);
        }
        $this->assertSame('III', ControlledSubstances::proposedGroup('Tramadol', 'pseudoefedrina'));
    }

    public function test_las_otras_nueve_imprimen_solo_la_mencion_del_articulo_245(): void
    {
        $nicergolina = collect([new ConsultationPrescription(['medication' => 'Nicergolina 30 mg', 'controlled_group' => 'II'])]);

        $aviso = ControlledSubstances::printNotice('II', $nicergolina, '1234567');
        $this->assertSame(['Nicergolina: sustancia incluida en la fracción II del artículo 245 de la Ley General de Salud desde el 14 de julio de 2026.'], $aviso['leyendas']);
        $this->assertNull(ControlledSubstances::printNotice(null, $nicergolina, '1234567'));
    }

    public function test_solo_cuenta_la_palabra_completa(): void
    {
        $this->assertSame(['norpseudoefedrina'], array_column(ControlledSubstances::detect('Norpseudoefedrina 25 mg'), 'clave'));
        $this->assertNull(ControlledSubstances::proposedGroup('Paracetamol 500 mg'));
        $this->assertNull(ControlledSubstances::proposedGroup('Tramadolina'));
        $this->assertNull(ControlledSubstances::proposedGroup(null, ''));
    }

    public function test_la_leyenda_impresa_respeta_el_grupo_que_eligio_el_medico(): void
    {
        $tramadol = collect([new ConsultationPrescription(['medication' => 'Tramadol 50 mg', 'controlled_group' => 'III'])]);

        $aviso = ControlledSubstances::printNotice('III', $tramadol, '1234567');
        $this->assertSame(ControlledSubstances::PRINT_TITLE, $aviso['titulo']);
        $this->assertCount(1, $aviso['leyendas']);
        $this->assertStringContainsString('se puede surtir hasta tres veces', $aviso['leyendas'][0]);
        $this->assertStringContainsString('comunicado de COFEPRIS al sector regulado', $aviso['leyendas'][0]);
        $this->assertFalse($aviso['falta_cedula']);

        // El médico lo puso en el grupo II: solo se dice que está en el art. 245, sin la regla de surtido.
        $aviso = ControlledSubstances::printNotice('II', $tramadol, '1234567');
        $this->assertSame(['Tramadol: sustancia incluida en la fracción III del artículo 245 de la Ley General de Salud desde el 14 de julio de 2026.'], $aviso['leyendas']);

        // No controlado: como hasta ahora, sin recuadro.
        $this->assertNull(ControlledSubstances::printNotice(null, $tramadol, '1234567'));
    }

    public function test_otras_recetas_controladas_se_imprimen_como_antes(): void
    {
        $clonazepam = collect([new ConsultationPrescription(['medication' => 'Clonazepam 2 mg', 'controlled_group' => 'III'])]);

        foreach (['I', 'II', 'III', 'IV', 'V'] as $grupo) {
            $this->assertNull(ControlledSubstances::printNotice($grupo, $clonazepam, '1234567'), $grupo);
        }
    }

    public function test_el_borrador_del_residente_avisa_sin_fijar_el_grupo(): void
    {
        $aviso = ControlledSubstances::draftWarning([['medication' => 'Tramadol 50 mg'], ['medication' => 'Paracetamol 500 mg']]);

        $this->assertStringContainsString('AVISO DE MEDICAMENTO CONTROLADO', $aviso);
        $this->assertStringContainsString('Tramadol (Tramadol 50 mg)', $aviso);
        $this->assertStringContainsString('Grupo de receta que se propone: III', $aviso);
        $this->assertStringNotContainsString('Paracetamol', $aviso);
        $this->assertSame('', ControlledSubstances::draftWarning([['medication' => 'Amoxicilina']]));

        $bupropion = ControlledSubstances::draftWarning([['medication' => 'Bupropión 150 mg']]);
        $this->assertStringContainsString('Que el médico revise el grupo de la receta', $bupropion);
        $this->assertStringNotContainsString('Grupo de receta que se propone', $bupropion);
    }

    public function test_sin_cedula_profesional_la_hoja_lo_advierte(): void
    {
        $tramadol = collect([new ConsultationPrescription(['medication' => 'Tramadol', 'controlled_group' => 'III'])]);

        $this->assertTrue(ControlledSubstances::printNotice('III', $tramadol, null)['falta_cedula']);
        $this->assertTrue(ControlledSubstances::printNotice('III', $tramadol, '  ')['falta_cedula']);
    }
}
