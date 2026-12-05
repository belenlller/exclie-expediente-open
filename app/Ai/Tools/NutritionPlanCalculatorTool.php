<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Domain\Nutrition\Services\CalorieCalculatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Calcula el plan nutricional de un paciente en un solo paso: VCT (gasto
 * energético por Mifflin/Harris-Benedict/rápido + objetivo) y su reparto en
 * macronutrientes (proteína/grasa/CHO/fibra/agua), según la hoja dietosintética
 * de una nutrióloga usuaria. Sin PHI: solo recibe números antropométricos.
 */
class NutritionPlanCalculatorTool implements Tool
{
    public function __construct(
        private readonly CalorieCalculatorService $calc = new CalorieCalculatorService,
    ) {}

    public function description(): string
    {
        return 'Calcula el plan nutricional de un paciente: el VCT (Valor Calórico Total / gasto '
            .'energético) y su reparto en macronutrientes — proteína, grasa, carbohidratos, fibra y agua. '
            .'Úsala cuando el médico pida calorías, distribución de macros, gramos de proteína o un plan de '
            .'dieta. La proteína se dosifica por PESO corporal (g/kg) o por % del VCT; el carbohidrato es el '
            .'remanente para que la suma cierre contra el VCT. Devuelve gramos, kcal y % de cada macro.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'weight_kg' => $schema->number()->description('Peso del paciente en kg')->required(),
            'height_cm' => $schema->number()->description('Talla en cm')->required(),
            'age' => $schema->integer()->description('Edad en años')->required(),
            'sex' => $schema->string()->description('Sexo: M/F (o masculino/femenino)')->required(),
            'activity' => $schema->string()
                ->enum(array_keys(CalorieCalculatorService::ACTIVITY_LEVELS))
                ->description('Nivel de actividad (default moderate)'),
            'goal' => $schema->string()
                ->enum(array_keys(CalorieCalculatorService::GOALS))
                ->description('Objetivo de peso (default maintain)'),
            'method' => $schema->string()
                ->enum(array_keys(CalorieCalculatorService::METHODS))
                ->description('Método de cálculo del gasto (default mifflin)'),
            'protein_g_per_kg' => $schema->number()
                ->description('Proteína por kg de PESO corporal (1.2–2.0). Default 1.2 g/kg.'),
            'protein_pct' => $schema->number()
                ->description('Alternativa: proteína como fracción del VCT (0.15–0.20). Ignorada si se da g/kg.'),
            'fat_pct' => $schema->number()
                ->description('Grasa como fracción del VCT (0.20–0.25). Default 0.25.'),
        ];
    }

    public function handle(Request $request): string
    {
        $activity = in_array($request['activity'], array_keys(CalorieCalculatorService::ACTIVITY_LEVELS), true)
            ? (string) $request['activity'] : 'moderate';
        $goal = in_array($request['goal'], array_keys(CalorieCalculatorService::GOALS), true)
            ? (string) $request['goal'] : 'maintain';
        $method = in_array($request['method'], array_keys(CalorieCalculatorService::METHODS), true)
            ? (string) $request['method'] : 'mifflin';

        $result = $this->calc->calculate(
            (float) $request['weight_kg'],
            (float) $request['height_cm'],
            (int) $request['age'],
            (string) $request['sex'],
            $activity,
            $goal,
            $method,
            null,
            null,
            isset($request['protein_g_per_kg']) ? (float) $request['protein_g_per_kg'] : null,
            isset($request['protein_pct']) ? (float) $request['protein_pct'] : null,
            isset($request['fat_pct']) ? (float) $request['fat_pct'] : null,
        );

        // Devolvemos lo esencial para que el modelo arme la respuesta sin ruido.
        return json_encode([
            'vct_kcal' => $result['target_kcal'],
            'gasto' => [
                'metodo' => $result['method_label'],
                'tmb' => $result['bmr'],
                'get' => $result['tdee'],
            ],
            'imc' => $result['weight']['bmi'],
            'macros' => $result['macros'],
        ], JSON_UNESCAPED_UNICODE);
    }
}
