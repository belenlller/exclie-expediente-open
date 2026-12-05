<?php

namespace Tests\Unit\Clinical\ClinicalMap;

use App\Domain\Clinical\Services\ClinicalMap\MedicationNameNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Clave de agrupación de medicamentos del mapa clínico. Nombres de fármacos genéricos; sin datos de pacientes.
 */
class MedicationNameNormalizerTest extends TestCase
{
    public static function mismasEscrituras(): array
    {
        return [
            'mayúsculas y punto final' => ['Metformina 850 mg', 'METFORMINA 850 MG.'],
            'unidad pegada' => ['Metformina 850 mg', 'metformina 850mg'],
            'acento y forma sólida' => ['Metformina 850 mg', 'Metformína 850 mg tabletas'],
            'unidad en plural y espacios' => ['Metformina 850 mg', '  metformina   850 Mgs '],
            'miligramos escrito' => ['Losartán 50 mg', 'losartan 50 miligramos'],
            'coma decimal' => ['Paracetamol 0.5 g', 'Paracetamol 0,5 gr'],
            'cápsulas' => ['Omeprazol 20 mg cápsulas', 'omeprazol 20mg'],
            'signos sueltos' => ['Amoxicilina/ácido clavulánico 875/125 mg', 'amoxicilina/acido clavulanico 875/125mg'],
            'decimal sin cero inicial' => ['Clonazepam 0.5 mg', 'Clonazepam .5 mg'],
            'coma decimal sin cero inicial' => ['Clonazepam 0.5 mg', 'clonazepam ,5mg'],
        ];
    }

    #[DataProvider('mismasEscrituras')]
    public function test_escrituras_distintas_del_mismo_medicamento_dan_la_misma_clave(string $a, string $b): void
    {
        $n = new MedicationNameNormalizer;

        $this->assertSame($n->key($a), $n->key($b));
        $this->assertNotSame('', $n->key($a));
    }

    public function test_dosis_distintas_no_se_juntan(): void
    {
        $n = new MedicationNameNormalizer;

        $this->assertNotSame($n->key('Losartán 50 mg'), $n->key('Losartán 100 mg'));
        $this->assertNotSame($n->key('Paracetamol 500 mg'), $n->key('Paracetamol 5 g'));
        $this->assertNotSame($n->key('Clonazepam 5 mg'), $n->key('Clonazepam .5 mg'));
    }

    public function test_la_clave_es_legible(): void
    {
        $n = new MedicationNameNormalizer;

        $this->assertSame('metformina 850 mg', $n->key('Metformína 850mg tabletas.'));
        $this->assertSame('paracetamol 0.5 g', $n->key('Paracetamol 0,5 gr'));
    }

    public function test_texto_vacio_no_tiene_clave_y_la_etiqueta_conserva_la_escritura(): void
    {
        $n = new MedicationNameNormalizer;

        $this->assertSame('', $n->key(null));
        $this->assertSame('', $n->key('   '));
        $this->assertSame('', $n->key('...'));
        $this->assertSame('Metformina 850 mg', $n->label("  Metformina   850 mg \n"));
    }
}
