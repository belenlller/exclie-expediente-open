<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Nutrition\Services\GeminiChefService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class GeminiHealthCommand extends Command
{
    protected $signature = 'gemini:health';

    protected $description = 'Verifica que el modelo Gemini configurado exista y soporte generateContent';

    public function handle(): int
    {
        $apiKey = config('services.gemini.api_key');

        if (empty($apiKey)) {
            $this->error('GEMINI_API_KEY no está configurada en .env');

            return self::FAILURE;
        }

        $configuredRaw = config('services.gemini.model', 'gemini-3.8-flash');
        $configured = GeminiChefService::prefixedModelId($configuredRaw);

        $this->info("Modelo configurado: {$configured}");
        $this->newLine();

        // Listar modelos disponibles
        $this->info('Consultando modelos disponibles...');

        $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
            ->get('https://generativelanguage.googleapis.com/v1beta/models', ['pageSize' => 1000]);

        if (! $response->ok()) {
            $this->error('Error al consultar ListModels: HTTP '.$response->status());

            return self::FAILURE;
        }

        $models = $response->json('models', []);

        if (empty($models)) {
            $this->error('No se encontraron modelos disponibles.');

            return self::FAILURE;
        }

        // Buscar el modelo configurado
        $found = null;
        $generateContentModels = [];

        foreach ($models as $m) {
            $methods = $m['supportedGenerationMethods'] ?? [];
            $supportsGenerate = in_array('generateContent', $methods, true);

            if ($supportsGenerate) {
                $generateContentModels[] = $m['name'];
            }

            if ($m['name'] === $configured) {
                $found = $m;
            }
        }

        // Resultado
        if ($found) {
            $this->info('Existe: SI');

            $methods = $found['supportedGenerationMethods'] ?? [];
            $supportsGenerate = in_array('generateContent', $methods, true);

            if ($supportsGenerate) {
                $this->info('Soporta generateContent: SI');
            } else {
                $this->warn('Soporta generateContent: NO');
                $this->warn('Métodos soportados: '.implode(', ', $methods));
                $this->warn('Se usará fallback: models/gemini-3.5-flash');
            }

            $this->newLine();
            $this->info("Display name: ".($found['displayName'] ?? '-'));
            $this->info("Input tokens: ".($found['inputTokenLimit'] ?? '-'));
            $this->info("Output tokens: ".($found['outputTokenLimit'] ?? '-'));
        } else {
            $this->error("Existe: NO — el modelo '{$configured}' no se encontró.");
            $this->warn('Se usará fallback: models/gemini-3.5-flash');
        }

        // Mostrar modelos que soportan generateContent
        $this->newLine();
        $this->info('Modelos con generateContent ('.count($generateContentModels).'):');

        $compact = array_map(
            fn (string $name) => $name === $configured ? "{$name}  <-- configurado" : $name,
            array_slice($generateContentModels, 0, 20)
        );

        foreach ($compact as $line) {
            $this->line("  {$line}");
        }

        if (count($generateContentModels) > 20) {
            $this->line('  ... y '.(count($generateContentModels) - 20).' más');
        }

        return self::SUCCESS;
    }
}
