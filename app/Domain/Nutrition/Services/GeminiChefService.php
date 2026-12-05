<?php

declare(strict_types=1);

namespace App\Domain\Nutrition\Services;

use App\Models\NutritionFood;
use Exception;
use Gemini;
use Gemini\Data\Content;
use Gemini\Data\GenerationConfig;
use Gemini\Enums\ResponseMimeType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class GeminiChefService
{
    private \Gemini\Client $client;

    private string $model;

    private ?string $lastUsedModel = null;

    private ?array $lastUsage = null;

    private const FALLBACK_MODEL = 'gemini-3.8-flash';

    private const LITE_MODEL = 'gemini-3.1-flash-lite-preview';

    private const SYSTEM_INSTRUCTION = <<<'PROMPT'
Eres un nutriólogo profesional. Tu tarea es generar UNA receta saludable y variada usando SOLAMENTE ingredientes de la lista proporcionada.

REGLAS:
1. Usa entre 3 y 8 ingredientes de la lista.
2. Las cantidades deben ser realistas para una porción individual.
3. Los pasos de preparación deben ser claros y concisos.
4. Responde ÚNICAMENTE con JSON válido, sin markdown ni texto adicional.
5. Incluye los macronutrientes estimados por receta (kcal, proteína, carbohidratos, grasa).

FORMATO DE RESPUESTA (JSON estricto):
{
  "name": "Nombre del platillo",
  "meal_type": "desayuno|comida|cena|colacion1|colacion2",
  "portions": 1,
  "ingredients": [
    {"name": "Nombre exacto del ingrediente", "quantity": 150, "unit": "g", "grams": 150}
  ],
  "steps": [
    "Paso 1...",
    "Paso 2..."
  ],
  "total_kcal": 450,
  "total_protein_g": 30,
  "total_carbs_g": 50,
  "total_fat_g": 15
}
PROMPT;

    public function __construct()
    {
        $apiKey = config('services.gemini.api_key');

        if (empty($apiKey)) {
            throw new Exception('GEMINI_API_KEY no está configurada en el archivo .env');
        }

        $this->client = Gemini::client($apiKey);
        $this->model = self::normalizeModelId(config('services.gemini.model', 'gemini-3.8-flash'));
    }

    public static function isConfigured(): bool
    {
        return ! empty(config('services.gemini.api_key'));
    }

    /**
     * Strip "models/" prefix — the PHP SDK adds it automatically via HasModel::parseModel().
     */
    public static function normalizeModelId(string $model): string
    {
        return str_starts_with($model, 'models/') ? substr($model, 7) : $model;
    }

    /**
     * Ensure "models/" prefix — required by the REST API (ListModels, etc.).
     */
    public static function prefixedModelId(string $model): string
    {
        return str_starts_with($model, 'models/') ? $model : "models/{$model}";
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function generate(array $ingredientNames, ?string $mealType = null): array
    {
        $list = implode(', ', $ingredientNames);

        $prompt = "Ingredientes disponibles: {$list}\n\n";
        if ($mealType) {
            $prompt .= "Tipo de comida: {$mealType}. Genera una receta apropiada para esta comida del día.\n\n";
        }
        $prompt .= 'Genera una receta saludable y creativa usando solo ingredientes de esta lista.';

        $systemContent = Content::parse(part: self::SYSTEM_INSTRUCTION);

        [$model, $text] = $this->withModelRetry(function (string $model) use ($systemContent, $prompt) {
            $response = $this->client
                ->generativeModel($model)
                ->withSystemInstruction($systemContent)
                ->withGenerationConfig(new GenerationConfig(
                    responseMimeType: ResponseMimeType::APPLICATION_JSON,
                    temperature: 0.7,
                ))
                ->generateContent($prompt);

            $this->captureUsage($response, $model);

            return [$model, $response->text()];
        });

        Log::info('GeminiChefService: respuesta recibida', ['model' => $model, 'length' => strlen($text)]);

        $data = $this->parseJson($text);
        $this->validateRecipeJson($data);

        return $data;
    }

    private const FULL_WEEKLY_SYSTEM_INSTRUCTION = <<<'PROMPT'
Eres un nutriólogo profesional certificado. Tu tarea es generar un PLAN ALIMENTICIO SEMANAL COMPLETO ENRIQUECIDO de 7 días con 5 comidas por día, usando SOLAMENTE ingredientes de la lista proporcionada.

REGLAS:
1. Genera exactamente 7 días (Lunes a Domingo) con 5 comidas cada uno: desayuno, colacion1, comida, colacion2, cena.
2. Las recetas deben ser variadas, creativas y saludables.
3. Usa entre 3 y 8 ingredientes de la lista por receta.
4. Las cantidades deben ser realistas para una porción individual.
5. Los pasos de preparación deben ser claros y concisos.
6. Responde ÚNICAMENTE con JSON válido, sin markdown ni texto adicional.
7. Incluye los macronutrientes estimados por comida (kcal, proteína, carbohidratos, grasa).
8. Incluye un "image_prompt" por comida: descripción visual corta (1 frase en inglés) del platillo terminado, pensada para generar imagen con IA.

FORMATO DE RESPUESTA (JSON estricto):
{
  "days": [
    {
      "day": "Lunes",
      "day_of_week": 1,
      "meals": [
        {
          "meal_code": "desayuno",
          "scheduled_time": "08:00",
          "recipe_name": "Nombre del platillo",
          "ingredients": [
            {"name": "Nombre exacto del ingrediente", "quantity": 150, "unit": "g", "grams": 150}
          ],
          "steps": ["Paso 1...", "Paso 2..."],
          "total_kcal": 450,
          "total_protein_g": 30,
          "total_carbs_g": 50,
          "total_fat_g": 15,
          "image_prompt": "A plate of scrambled eggs with spinach and cherry tomatoes, overhead shot, natural lighting"
        }
      ]
    }
  ]
}

HORARIOS POR COMIDA:
- desayuno: 08:00
- colacion1: 11:00
- comida: 14:00
- colacion2: 17:00
- cena: 20:00
PROMPT;

    private const WEEKLY_SYSTEM_INSTRUCTION = <<<'PROMPT'
Eres un nutriólogo profesional certificado. Tu tarea es generar un PLAN ALIMENTICIO SEMANAL COMPLETO de 7 días con 5 comidas por día, usando SOLAMENTE ingredientes de la lista proporcionada.

REGLAS:
1. Genera exactamente 7 días (Lunes a Domingo) con 5 comidas cada uno: desayuno, colacion1, comida, colacion2, cena.
2. Las recetas deben ser variadas, creativas y saludables.
3. Usa entre 3 y 8 ingredientes de la lista por receta.
4. Las cantidades deben ser realistas para una porción individual.
5. Los pasos de preparación deben ser claros y concisos.
6. Responde ÚNICAMENTE con JSON válido, sin markdown ni texto adicional.
7. Incluye los macronutrientes estimados por comida (kcal, proteína, carbohidratos, grasa).

FORMATO DE RESPUESTA (JSON estricto):
{
  "days": [
    {
      "day": "Lunes",
      "day_of_week": 1,
      "meals": [
        {
          "meal_code": "desayuno",
          "scheduled_time": "08:00",
          "recipe_name": "Nombre del platillo",
          "ingredients": [
            {"name": "Nombre exacto del ingrediente", "quantity": 150, "unit": "g", "grams": 150}
          ],
          "steps": ["Paso 1...", "Paso 2..."],
          "total_kcal": 450,
          "total_protein_g": 30,
          "total_carbs_g": 50,
          "total_fat_g": 15
        }
      ]
    }
  ]
}

HORARIOS POR COMIDA:
- desayuno: 08:00
- colacion1: 11:00
- comida: 14:00
- colacion2: 17:00
- cena: 20:00
PROMPT;

    public function generateWeeklyPlan(array $ingredientNames, int $numDays = 7, string $extraInstructions = ''): array
    {
        $list = implode(', ', $ingredientNames);

        $prompt = "Ingredientes disponibles: {$list}\n\nGenera un plan alimenticio completo de {$numDays} días con 5 comidas por día. Usa solamente ingredientes de esta lista. Las recetas deben ser variadas y creativas.";
        if ($extraInstructions !== '') {
            $prompt .= "\n\nInstrucciones adicionales: {$extraInstructions}";
        }

        $systemContent = Content::parse(part: self::WEEKLY_SYSTEM_INSTRUCTION);

        [$model, $text] = $this->withModelRetry(function (string $model) use ($systemContent, $prompt) {
            $response = $this->client
                ->generativeModel($model)
                ->withSystemInstruction($systemContent)
                ->withGenerationConfig(new GenerationConfig(
                    maxOutputTokens: 65536,
                    responseMimeType: ResponseMimeType::APPLICATION_JSON,
                    temperature: 0.7,
                ))
                ->generateContent($prompt);

            $this->captureUsage($response, $model);

            return [$model, $response->text()];
        });

        Log::info('GeminiChefService: weekly plan recibido', ['model' => $model, 'length' => strlen($text)]);

        $data = $this->parseJson($text);
        $this->validateWeeklyPlanJson($data);

        return $data;
    }

    public function generateFullWeeklyPlan(array $ingredientNames): array
    {
        $list = implode(', ', $ingredientNames);

        $prompt = "Ingredientes disponibles: {$list}\n\nGenera un plan alimenticio semanal completo enriquecido de 7 días con 5 comidas por día. Usa solamente ingredientes de esta lista. Las recetas deben ser variadas y creativas. Incluye image_prompt para cada comida.";

        $systemContent = Content::parse(part: self::FULL_WEEKLY_SYSTEM_INSTRUCTION);

        $liteModel = self::LITE_MODEL;
        $response = $this->client
            ->generativeModel($liteModel)
            ->withSystemInstruction($systemContent)
            ->withGenerationConfig(new GenerationConfig(
                maxOutputTokens: 65536,
                responseMimeType: ResponseMimeType::APPLICATION_JSON,
                temperature: 0.7,
            ))
            ->generateContent($prompt);

        $this->captureUsage($response, $liteModel);
        $text = $response->text();

        Log::info('GeminiChefService: full weekly plan recibido', ['model' => $liteModel, 'length' => strlen($text)]);

        $data = $this->parseJson($text);
        $this->validateWeeklyPlanJson($data);

        return $data;
    }

    /**
     * Resolve the model to use, caching the result to avoid repeated API probes.
     * Cache key includes the configured model so a config change naturally busts it.
     */
    private function resolveModel(): string
    {
        $ttl = (int) config('services.gemini.model_cache_ttl', 15);

        return Cache::remember($this->cacheKey(), now()->addMinutes($ttl), function () {
            return $this->probeModel();
        });
    }

    /**
     * Quick probe: countTokens is cheap and confirms the model exists + supports generation.
     * Falls back to FALLBACK_MODEL on "not found" / "not supported".
     */
    private function probeModel(): string
    {
        try {
            $this->client
                ->generativeModel($this->model)
                ->countTokens('ping');

            return $this->model;
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'not found') || str_contains($msg, 'not supported')) {
                Log::warning('GeminiChefService: modelo configurado no disponible, usando fallback', [
                    'configured' => $this->model,
                    'fallback' => self::FALLBACK_MODEL,
                ]);

                return self::FALLBACK_MODEL;
            }

            throw $e;
        }
    }

    /**
     * Wrap an API call with automatic model-cache invalidation + single retry.
     * If the cached model fails at generation time, bust the cache, re-probe, and retry once.
     */
    private function withModelRetry(callable $operation): mixed
    {
        $model = $this->resolveModel();

        try {
            return $operation($model);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'not found') || str_contains($msg, 'not supported')) {
                Log::warning('GeminiChefService: modelo cacheado falló en runtime, re-probando', ['model' => $model]);
                Cache::forget($this->cacheKey());
                $model = $this->resolveModel();

                return $operation($model);
            }

            throw $e;
        }
    }

    private function cacheKey(): string
    {
        return "gemini:resolved_model:{$this->model}";
    }

    private function validateRecipeJson(array $data): void
    {
        foreach (['name', 'ingredients', 'steps'] as $key) {
            if (! isset($data[$key])) {
                throw new Exception("JSON de Gemini incompleto: falta '{$key}'");
            }
        }

        if (! is_array($data['ingredients']) || empty($data['ingredients'])) {
            throw new Exception("JSON de Gemini incompleto: 'ingredients' debe ser un array no vacío");
        }
    }

    private function validateWeeklyPlanJson(array $data): void
    {
        if (! isset($data['days']) || ! is_array($data['days'])) {
            throw new Exception("JSON de Gemini incompleto: falta 'days'");
        }

        $dayCount = count($data['days']);
        if ($dayCount < 7) {
            throw new Exception("JSON de Gemini incompleto: se esperaban 7 días, se recibieron {$dayCount}");
        }

        foreach ($data['days'] as $i => $day) {
            if (! isset($day['meals']) || ! is_array($day['meals'])) {
                throw new Exception("JSON de Gemini incompleto: día ".($i + 1)." sin 'meals'");
            }

            foreach ($day['meals'] as $j => $meal) {
                if (empty($meal['recipe_name']) && empty($meal['name'])) {
                    Log::warning('GeminiChefService: comida sin nombre', ['day' => $i + 1, 'meal' => $j]);
                }

                if (! isset($meal['ingredients']) || ! is_array($meal['ingredients']) || empty($meal['ingredients'])) {
                    throw new Exception("JSON de Gemini incompleto: día ".($i + 1).", comida ".($j + 1)." sin ingredientes");
                }
            }
        }
    }

    public static function buildShoppingList(array $planData, int $orgId): array
    {
        $aggregated = [];

        foreach ($planData['days'] ?? [] as $day) {
            foreach ($day['meals'] ?? [] as $meal) {
                foreach ($meal['ingredients'] ?? [] as $item) {
                    $key = mb_strtolower(trim($item['name'] ?? ''));
                    if ($key === '') {
                        continue;
                    }
                    if (! isset($aggregated[$key])) {
                        $aggregated[$key] = [
                            'name' => $item['name'],
                            'total_grams' => 0,
                        ];
                    }
                    $aggregated[$key]['total_grams'] += (float) ($item['grams'] ?? $item['quantity'] ?? 0);
                }
            }
        }

        $foodFamilies = NutritionFood::query()
            ->where('organization_id', $orgId)
            ->where('is_active', true)
            ->pluck('family', 'name')
            ->mapWithKeys(fn ($family, $name) => [mb_strtolower($name) => $family])
            ->toArray();

        $grouped = [];
        foreach ($aggregated as $key => $data) {
            $family = $foodFamilies[$key] ?? 'Sin categoría';
            $family = $family ?: 'Sin categoría';
            $grouped[$family][] = [
                'name' => $data['name'],
                'total_grams' => round($data['total_grams']),
                'unit' => 'g',
            ];
        }

        ksort($grouped);

        return $grouped;
    }

    public function getLastUsedModel(): ?string
    {
        return $this->lastUsedModel;
    }

    public function getLastUsage(): ?array
    {
        return $this->lastUsage;
    }

    private function captureUsage($response, string $model): void
    {
        $this->lastUsedModel = $model;

        try {
            $meta = $response->usageMetadata ?? null;
            if ($meta) {
                $this->lastUsage = [
                    'promptTokenCount' => $meta->promptTokenCount ?? 0,
                    'candidatesTokenCount' => $meta->candidatesTokenCount ?? 0,
                ];
            }
        } catch (\Throwable) {
            $this->lastUsage = null;
        }
    }

    public function generateInstructions(string $recipeName, array $ingredientNames): string
    {
        $list = implode(', ', $ingredientNames);

        $prompt = "Receta: {$recipeName}\nIngredientes: {$list}\n\nGenera los pasos de preparación de forma clara, numerada y concisa en español. Incluye tiempos de cocción y temperaturas cuando aplique. Solo los pasos, sin introducción ni despedida.";

        [$model, $text] = $this->withModelRetry(function (string $model) use ($prompt) {
            $response = $this->client
                ->generativeModel($model)
                ->withGenerationConfig(new GenerationConfig(
                    maxOutputTokens: 2048,
                    temperature: 0.5,
                ))
                ->generateContent($prompt);

            $this->captureUsage($response, $model);

            return [$model, $response->text()];
        });

        Log::info('GeminiChefService: instructions generated', ['model' => $model, 'recipe' => $recipeName]);

        return trim($text);
    }

    private function parseJson(string $raw): array
    {
        // Limpiar markdown fences si las hay
        $clean = preg_replace('/```(?:json)?\s*/i', '', $raw);
        $clean = trim($clean);

        $decoded = json_decode($clean, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::error('GeminiChefService: JSON inválido', ['raw' => $raw]);
            throw new Exception('La respuesta de Gemini no es JSON válido: '.json_last_error_msg());
        }

        return $decoded;
    }
}
