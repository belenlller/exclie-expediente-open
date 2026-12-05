<?php

namespace Tests\Unit\Clinical;

use App\Domain\Clinical\Services\StudyOrderTypeNormalizer;
use PHPUnit\Framework\TestCase;

/** Tipo de orden de estudio (D-10) por palabra completa y sin acentos (N2 de la revisión del 2026-11-28). */
class StudyOrderTypeNormalizerTest extends TestCase
{
    public function test_no_confunde_palabras_que_contienen_una_clave_de_gabinete(): void
    {
        $this->assertSame('Laboratorio', StudyOrderTypeNormalizer::normalize(null, 'Nivel sérico de tacrolimus'));
        $this->assertSame('Laboratorio', StudyOrderTypeNormalizer::normalize('otro', 'Nivel sérico de tacrolimus'));
        $this->assertSame('Laboratorio', StudyOrderTypeNormalizer::normalize(null, 'Carga viral virus hepatitis C'));
        $this->assertSame('Laboratorio', StudyOrderTypeNormalizer::normalize(null, 'Anticuerpos contra virus del papiloma'));
    }

    public function test_reconoce_gabinete_por_palabra_completa_con_o_sin_acentos(): void
    {
        foreach (['TAC de cráneo', 'US abdominal', 'Ultrasonido pélvico', 'Rx de tórax', 'TOMOGRAFIA de abdomen', 'Tomografía simple', 'Electrocardiograma'] as $name) {
            $this->assertSame('Gabinete', StudyOrderTypeNormalizer::normalize(null, $name), $name);
        }
    }

    public function test_el_tipo_explicito_manda_sobre_el_nombre(): void
    {
        $this->assertSame('Laboratorio', StudyOrderTypeNormalizer::normalize('Laboratorio', 'Rx de tórax'));
        $this->assertSame('Gabinete', StudyOrderTypeNormalizer::normalize('imagen', 'Biometría hemática'));
        $this->assertSame('Gabinete', StudyOrderTypeNormalizer::normalize('Imágenes', 'Estudio'));
    }
}
