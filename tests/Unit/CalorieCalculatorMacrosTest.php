<?php

namespace Tests\Unit;

use App\Domain\Nutrition\Services\CalorieCalculatorService;
use PHPUnit\Framework\TestCase;

/**
 * Reparto de macronutrientes a partir del VCT (hoja dietosintética de una nutrióloga usuaria).
 * Sin DB: el servicio es aritmética pura.
 */
class CalorieCalculatorMacrosTest extends TestCase
{
    private CalorieCalculatorService $calc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calc = new CalorieCalculatorService;
    }

    public function test_macros_por_porcentaje_del_vct(): void
    {
        // VCT 2000, peso 80, proteína 20% del VCT, grasa 25%.
        $m = $this->calc->macros(2000, 80, proteinGPerKg: null, proteinPct: 0.20, fatPct: 0.25);

        // Proteína: 2000×0.20/4 = 100 g, 400 kcal, 20%.
        $this->assertEqualsWithDelta(100.0, $m['protein']['grams'], 0.01);
        $this->assertEqualsWithDelta(400.0, $m['protein']['kcal'], 0.01);
        $this->assertSame('percent', $m['protein']['method']);

        // Grasa: 2000×0.25 = 500 kcal → 55.6 g.
        $this->assertEqualsWithDelta(500.0, $m['fat']['kcal'], 0.01);
        $this->assertEqualsWithDelta(55.6, $m['fat']['grams'], 0.05);

        // CHO remanente: 2000 − 400 − 500 = 1100 kcal → 275 g.
        $this->assertEqualsWithDelta(1100.0, $m['cho']['kcal'], 0.01);
        $this->assertEqualsWithDelta(275.0, $m['cho']['grams'], 0.01);

        // La suma de kcal de los 3 macros cierra contra el VCT.
        $this->assertEqualsWithDelta(
            2000.0,
            $m['protein']['kcal'] + $m['fat']['kcal'] + $m['cho']['kcal'],
            0.5
        );

        // Fibra: 2000/1000×14 = 28 g.
        $this->assertEqualsWithDelta(28.0, $m['fiber_g'], 0.01);

        // Agua: peso × 30–35 mL.
        $this->assertSame(2400, $m['water_ml']['min']);
        $this->assertSame(2800, $m['water_ml']['max']);
        $this->assertSame(2600, $m['water_ml']['mid']);

        $this->assertEmpty($m['warnings']);
    }

    public function test_proteina_por_peso_corporal_no_por_edad(): void
    {
        // 1.5 g/kg × 80 kg = 120 g (NO depende de la edad).
        $m = $this->calc->macros(2000, 80, proteinGPerKg: 1.5);

        $this->assertSame('per_kg', $m['protein']['method']);
        $this->assertEqualsWithDelta(120.0, $m['protein']['grams'], 0.01);
        $this->assertEqualsWithDelta(480.0, $m['protein']['kcal'], 0.01);
        $this->assertEqualsWithDelta(1.5, $m['protein']['g_per_kg'], 0.01);

        // CHO remanente: 2000 − 480 − 500 = 1020 kcal → 255 g.
        $this->assertEqualsWithDelta(255.0, $m['cho']['grams'], 0.01);
    }

    public function test_defaults_bariatricos_proteina_por_peso_y_grasa_25(): void
    {
        // Sin parámetros: 1.2 g/kg + grasa 25%.
        $m = $this->calc->macros(2000, 80);

        $this->assertSame('per_kg', $m['protein']['method']);
        $this->assertEqualsWithDelta(96.0, $m['protein']['grams'], 0.01); // 80×1.2
        $this->assertEqualsWithDelta(500.0, $m['fat']['kcal'], 0.01);     // 2000×0.25
    }

    public function test_advierte_cuando_proteina_y_grasa_exceden_el_vct(): void
    {
        // VCT bajo (1000), proteína 2 g/kg × 100 = 200 g = 800 kcal, grasa 25% = 250 kcal.
        // 800 + 250 = 1050 > 1000 → CHO no puede ser negativo.
        $m = $this->calc->macros(1000, 100, proteinGPerKg: 2.0, fatPct: 0.25);

        $this->assertNotEmpty($m['warnings']);
        $this->assertEqualsWithDelta(0.0, $m['cho']['grams'], 0.01);
        $this->assertEqualsWithDelta(0.0, $m['cho']['kcal'], 0.01);
    }

    public function test_calculate_incluye_bloque_macros(): void
    {
        $r = $this->calc->calculate(
            weightKg: 80,
            heightCm: 175,
            age: 40,
            sex: 'M',
            activity: 'moderate',
            goal: 'maintain',
            method: 'mifflin',
        );

        $this->assertArrayHasKey('macros', $r);
        $this->assertArrayHasKey('protein', $r['macros']);
        // El VCT del bloque macros coincide con el target del cálculo.
        $this->assertEqualsWithDelta($r['target_kcal'], $r['macros']['vct_kcal'], 0.5);
    }
}
