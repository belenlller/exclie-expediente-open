<?php

namespace Tests\Unit;

use App\Domain\Clinical\Services\Scoring\QuestionnaireScorer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QuestionnaireScorerTest extends TestCase
{
    private QuestionnaireScorer $scorer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scorer = new QuestionnaireScorer;
    }

    /** Lista de ítems estándar contiguos 1..n. */
    private function standardItems(int $n): array
    {
        $items = [];
        for ($i = 1; $i <= $n; $i++) {
            $items[] = ['number' => $i, 'scale' => 'standard'];
        }

        return $items;
    }

    public function test_bruto_simple_sin_basal_ni_techo(): void
    {
        $items = $this->standardItems(5);
        $responses = [1 => 2, 2 => 1, 3 => 2, 4 => 0, 5 => 1];

        $r = $this->scorer->scoreSubdomain($items, startItem: 1, responses: $responses);

        // Calculado a mano: 2+1+2+0+1 = 6, sin basal, sin techo.
        $this->assertSame(6, $r['raw']);
        $this->assertSame(0, $r['basal_points']);
        $this->assertNull($r['ceiling_item']);
        $this->assertFalse($r['reached_ceiling']);
    }

    public function test_techo_de_cinco_ceros_detiene_la_suma(): void
    {
        $items = $this->standardItems(10);
        // Ceros consecutivos en ítems 3,4,5,6,7 => techo en ítem 7. Los 8,9,10 (=2) NO suman.
        $responses = [1 => 2, 2 => 1, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0, 8 => 2, 9 => 2, 10 => 2];

        $r = $this->scorer->scoreSubdomain($items, startItem: 1, responses: $responses);

        // 2+1+0+0+0+0+0 = 3 (los 2,2,2 posteriores al techo quedan fuera).
        $this->assertSame(3, $r['raw']);
        $this->assertSame(7, $r['ceiling_item']);
        $this->assertTrue($r['reached_ceiling']);
    }

    public function test_items_previos_al_inicio_cuentan_como_dos(): void
    {
        $items = $this->standardItems(10);
        // Inicio en 5 => ítems 1..4 son basal (4 x 2 = 8). Administrados 5..8, luego termina.
        $responses = [5 => 2, 6 => 1, 7 => 0, 8 => 0];

        $r = $this->scorer->scoreSubdomain($items, startItem: 5, responses: $responses, basalValue: 2);

        $this->assertSame(4, $r['basal_count']);
        $this->assertSame(8, $r['basal_points']);
        $this->assertSame(3, $r['administered_sum']);   // 2+1+0+0
        // Total a mano: 8 (basal) + 3 (administrado) = 11.
        $this->assertSame(11, $r['raw']);
        $this->assertFalse($r['reached_ceiling']);
    }

    public function test_basal_configurable_no_es_dos(): void
    {
        $items = $this->standardItems(6);
        $responses = [4 => 2, 5 => 1, 6 => 0];

        // basalValue = 1 (configurable / pendiente de validar): ítems 1..3 => 3 x 1 = 3.
        $r = $this->scorer->scoreSubdomain($items, startItem: 4, responses: $responses, basalValue: 1);

        $this->assertSame(3, $r['basal_points']);
        $this->assertSame(6, $r['raw']); // 3 + (2+1+0)
    }

    public function test_yes_no_acepta_dos_y_cero(): void
    {
        $items = [['number' => 1, 'scale' => 'yes_no']];

        $this->assertSame(2, $this->scorer->scoreSubdomain($items, 1, [1 => 2])['raw']);
        $this->assertSame(0, $this->scorer->scoreSubdomain($items, 1, [1 => 0])['raw']);
    }

    public function test_yes_no_rechaza_el_valor_uno(): void
    {
        $items = [['number' => 1, 'scale' => 'yes_no']];

        $this->expectException(InvalidArgumentException::class);
        $this->scorer->scoreSubdomain($items, 1, [1 => 1]);
    }

    public function test_caso_combinado_basal_administrado_y_techo(): void
    {
        $items = $this->standardItems(12);
        // Inicio en 4 => basal ítems 1..3 (3 x 2 = 6).
        // Administrados 4..12: 2,2,1,0,0,0,0,0,2  -> ceros consecutivos 7..11 => techo en 11.
        // El ítem 12 (=2) queda fuera. Administrado hasta 11: 2+2+1+0+0+0+0+0 = 5.
        $responses = [4 => 2, 5 => 2, 6 => 1, 7 => 0, 8 => 0, 9 => 0, 10 => 0, 11 => 0, 12 => 2];

        $r = $this->scorer->scoreSubdomain($items, startItem: 4, responses: $responses);

        $this->assertSame(6, $r['basal_points']);
        $this->assertSame(5, $r['administered_sum']);
        $this->assertSame(11, $r['ceiling_item']);
        $this->assertTrue($r['reached_ceiling']);
        // Bruto total calculado a mano: 6 + 5 = 11.
        $this->assertSame(11, $r['raw']);
    }

    public function test_resolve_start_item_por_edad(): void
    {
        $startPoints = [
            ['age_min' => 0, 'age_max' => 2, 'start_item' => 1],
            ['age_min' => 3, 'age_max' => 5, 'start_item' => 11],
            ['age_min' => 6, 'age_max' => 7, 'start_item' => 15],
            ['age_min' => 8, 'age_max' => null, 'start_item' => 19],
        ];

        $this->assertSame(1, $this->scorer->resolveStartItem($startPoints, 1.5));
        $this->assertSame(11, $this->scorer->resolveStartItem($startPoints, 4));
        $this->assertSame(19, $this->scorer->resolveStartItem($startPoints, 40)); // banda abierta 8+
    }

    public function test_conducta_problematica_queda_fuera_del_adaptativo_y_abc(): void
    {
        $instrumentSpec = [
            'basal_pre_start_value' => 2,
            'ceiling_consecutive_zeros' => 5,
            'subdomains' => [
                [
                    'code' => 'REC',
                    'kind' => 'adaptive',
                    'domain_code' => 'COM',
                    'items' => $this->standardItems(4),
                ],
                [
                    'code' => 'PB_A',
                    'kind' => 'problem_behavior',
                    'domain_code' => 'PB',
                    'items' => [
                        ['number' => 1, 'scale' => 'problem'],
                        ['number' => 2, 'scale' => 'problem'],
                    ],
                ],
            ],
        ];

        $result = $this->scorer->scoreInstrument(
            $instrumentSpec,
            startItemsBySubdomain: ['REC' => 1],
            responsesBySubdomain: [
                'REC' => [1 => 2, 2 => 2, 3 => 1, 4 => 0], // adaptativo bruto = 5
                'PB_A' => [1 => 2, 2 => 1],                // conducta bruto = 3
            ],
        );

        // El adaptativo NO incluye la conducta problemática.
        $this->assertSame(5, $result['adaptive_subdomains']['REC']['raw']);
        $this->assertArrayHasKey('COM', $result['adaptive_domains']);
        $this->assertArrayNotHasKey('PB', $result['adaptive_domains']);
        $this->assertSame(5, array_sum($result['adaptive_domains'])); // sin la conducta

        // La conducta vive en su propio bucket, marcada como invertida.
        $this->assertSame(3, $result['problem_behavior']['PB_A']['raw']);
        $this->assertTrue($result['problem_behavior']['PB_A']['reverse_meaning']);

        // Frontera de licencia: el ABC/compuesto NO se calcula.
        $this->assertNull($result['abc']);
        $this->assertSame('raw_scores_only', $result['license_boundary']);
    }
}
