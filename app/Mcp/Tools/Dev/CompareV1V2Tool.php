<?php

namespace App\Mcp\Tools\Dev;

use App\Mcp\Concerns\AuditsToolUsage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('compare-v1-v2')]
#[Title('Compare V1 V2')]
#[Description('Compara una página V1 con su equivalente V2. Analiza: defineProps, imports, tamaño de template/script, componentes usados. Ejemplo: "Patients/Index", "Consultations/Show".')]
#[IsReadOnly]
class CompareV1V2Tool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->string('Ruta de la página relativa a Pages/ (e.g. "Patients/Index", "Consultations/Show")'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $page = trim($request->string('page'));

        if (! $page) {
            $this->audit($request, 'dev', 'compare-v1-v2', compact('page'), false, 'Página vacía', $this->elapsed($startTime));

            return Response::error('Se requiere el nombre de la página (e.g. "Patients/Index").');
        }

        try {
            // Ensure .vue extension
            $pagePath = str_ends_with($page, '.vue') ? $page : "{$page}.vue";

            $v1Path = resource_path("js/Pages/{$pagePath}");
            $v2Path = resource_path("js/Pages/V2/{$pagePath}");

            $v1Exists = file_exists($v1Path);
            $v2Exists = file_exists($v2Path);

            if (! $v1Exists && ! $v2Exists) {
                $this->audit($request, 'dev', 'compare-v1-v2', compact('page'), false, 'Ninguna versión encontrada', $this->elapsed($startTime));

                return Response::error("Ninguna versión encontrada:\n  V1: Pages/{$pagePath}\n  V2: Pages/V2/{$pagePath}");
            }

            $output = "--- Comparación V1 vs V2: {$page} ---\n\n";

            $v1Analysis = $v1Exists ? $this->analyzeVueFile($v1Path) : null;
            $v2Analysis = $v2Exists ? $this->analyzeVueFile($v2Path) : null;

            // Status
            $output .= "Estado:\n";
            $output .= '  V1: ' . ($v1Exists ? 'EXISTE' : 'NO EXISTE') . "\n";
            $output .= '  V2: ' . ($v2Exists ? 'EXISTE' : 'NO EXISTE') . "\n\n";

            if ($v1Exists && $v2Exists) {
                // Side-by-side comparison
                $output .= sprintf("%-40s %-20s %-20s\n", 'Métrica', 'V1', 'V2');
                $output .= str_repeat('-', 80) . "\n";

                $output .= sprintf("%-40s %-20s %-20s\n", 'Tamaño archivo',
                    number_format(filesize($v1Path) / 1024, 1) . ' KB',
                    number_format(filesize($v2Path) / 1024, 1) . ' KB'
                );
                $output .= sprintf("%-40s %-20s %-20s\n", 'Líneas totales',
                    $v1Analysis['totalLines'],
                    $v2Analysis['totalLines']
                );
                $output .= sprintf("%-40s %-20s %-20s\n", 'Líneas template',
                    $v1Analysis['templateLines'],
                    $v2Analysis['templateLines']
                );
                $output .= sprintf("%-40s %-20s %-20s\n", 'Líneas script',
                    $v1Analysis['scriptLines'],
                    $v2Analysis['scriptLines']
                );
                $output .= sprintf("%-40s %-20s %-20s\n", 'Líneas style',
                    $v1Analysis['styleLines'],
                    $v2Analysis['styleLines']
                );
                $output .= sprintf("%-40s %-20s %-20s\n", 'Número de props',
                    count($v1Analysis['props']),
                    count($v2Analysis['props'])
                );
                $output .= sprintf("%-40s %-20s %-20s\n", 'Número de imports',
                    count($v1Analysis['imports']),
                    count($v2Analysis['imports'])
                );

                // Props comparison
                $output .= "\nProps:\n";
                $allProps = array_unique(array_merge($v1Analysis['props'], $v2Analysis['props']));
                sort($allProps);
                foreach ($allProps as $prop) {
                    $inV1 = in_array($prop, $v1Analysis['props']) ? 'SI' : '-';
                    $inV2 = in_array($prop, $v2Analysis['props']) ? 'SI' : '-';
                    $output .= sprintf("  %-38s %-20s %-20s\n", $prop, $inV1, $inV2);
                }

                // Imports comparison
                $output .= "\nImports V1:\n";
                foreach ($v1Analysis['imports'] as $imp) {
                    $output .= "  {$imp}\n";
                }
                $output .= "\nImports V2:\n";
                foreach ($v2Analysis['imports'] as $imp) {
                    $output .= "  {$imp}\n";
                }

                // UI library usage
                $output .= "\nBiblioteca UI:\n";
                $output .= '  V1 PrimeVue imports: ' . count($v1Analysis['primeVueImports']) . "\n";
                foreach ($v1Analysis['primeVueImports'] as $pv) {
                    $output .= "    {$pv}\n";
                }
                $output .= '  V2 Vuetify components: ' . count($v2Analysis['vuetifyComponents']) . "\n";
                foreach ($v2Analysis['vuetifyComponents'] as $vc) {
                    $output .= "    {$vc}\n";
                }

                // PrimeVue in V2 warning
                if (! empty($v2Analysis['primeVueImports'])) {
                    $output .= "\nADVERTENCIA: V2 contiene imports de PrimeVue (debería usar solo Vuetify):\n";
                    foreach ($v2Analysis['primeVueImports'] as $pv) {
                        $output .= "  {$pv}\n";
                    }
                }
            } elseif ($v1Exists) {
                $output .= "Solo existe V1. Análisis:\n\n";
                $output .= $this->formatAnalysis($v1Analysis, 'V1');
                $output .= "\nAcción: Crear la versión V2 con Vuetify.\n";
            } else {
                $output .= "Solo existe V2. Análisis:\n\n";
                $output .= $this->formatAnalysis($v2Analysis, 'V2');
                $output .= "\nNota: V1 no existe o fue migrada completamente.\n";
            }

            $this->audit($request, 'dev', 'compare-v1-v2', compact('page'), true, null, $this->elapsed($startTime));

            return Response::text($output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'compare-v1-v2', compact('page'), $e, $this->elapsed($startTime), "Error comparando V1/V2");
        }
    }

    /**
     * @return array{totalLines: int, templateLines: int, scriptLines: int, styleLines: int, props: list<string>, imports: list<string>, primeVueImports: list<string>, vuetifyComponents: list<string>}
     */
    private function analyzeVueFile(string $path): array
    {
        $content = file_get_contents($path);
        $lines = explode("\n", $content);

        // Template lines
        $templateLines = 0;
        if (preg_match('/<template>(.*?)<\/template>/s', $content, $m)) {
            $templateLines = substr_count($m[1], "\n") + 1;
        }

        // Script lines
        $scriptLines = 0;
        if (preg_match('/<script[^>]*>(.*?)<\/script>/s', $content, $m)) {
            $scriptLines = substr_count($m[1], "\n") + 1;
        }

        // Style lines
        $styleLines = 0;
        if (preg_match('/<style[^>]*>(.*?)<\/style>/s', $content, $m)) {
            $styleLines = substr_count($m[1], "\n") + 1;
        }

        // Imports
        $imports = [];
        if (preg_match_all('/import\s+(?:.+?\s+from\s+)?[\'"](.+?)[\'"]/', $content, $matches)) {
            $imports = $matches[1];
        }

        // Props (from defineProps)
        $props = [];
        if (preg_match('/defineProps\s*<?\s*\(\s*\{([^}]*)\}/s', $content, $m)) {
            if (preg_match_all('/(\w+)\s*:/m', $m[1], $propMatches)) {
                $props = $propMatches[1];
            }
        }
        // Also check TypeScript-style defineProps
        if (preg_match('/defineProps\s*<\s*\{([^}]*)\}/s', $content, $m)) {
            if (preg_match_all('/(\w+)\s*[?:]?\s*:/m', $m[1], $propMatches)) {
                $props = array_unique(array_merge($props, $propMatches[1]));
            }
        }

        // PrimeVue imports
        $primeVueImports = [];
        if (preg_match_all('/import\s+.+?\s+from\s+[\'"](?:primevue|@primevue)\/([^"\']+)[\'"]/', $content, $matches)) {
            $primeVueImports = $matches[1];
        }

        // Vuetify components (v-* usage in template)
        $vuetifyComponents = [];
        if (preg_match('/<template>(.*?)<\/template>/s', $content, $m)) {
            if (preg_match_all('/<(v-[\w-]+)/', $m[1], $matches)) {
                $vuetifyComponents = array_unique($matches[1]);
                sort($vuetifyComponents);
            }
        }

        return [
            'totalLines' => count($lines),
            'templateLines' => $templateLines,
            'scriptLines' => $scriptLines,
            'styleLines' => $styleLines,
            'props' => $props,
            'imports' => $imports,
            'primeVueImports' => $primeVueImports,
            'vuetifyComponents' => $vuetifyComponents,
        ];
    }

    private function formatAnalysis(array $analysis, string $label): string
    {
        $output = "  Líneas totales: {$analysis['totalLines']}\n";
        $output .= "  Template: {$analysis['templateLines']} líneas\n";
        $output .= "  Script: {$analysis['scriptLines']} líneas\n";
        $output .= "  Style: {$analysis['styleLines']} líneas\n";
        $output .= '  Props: ' . implode(', ', $analysis['props']) . "\n";
        $output .= "  Imports:\n";
        foreach ($analysis['imports'] as $imp) {
            $output .= "    {$imp}\n";
        }
        if (! empty($analysis['primeVueImports'])) {
            $output .= "  PrimeVue imports:\n";
            foreach ($analysis['primeVueImports'] as $pv) {
                $output .= "    {$pv}\n";
            }
        }
        if (! empty($analysis['vuetifyComponents'])) {
            $output .= "  Vuetify components:\n";
            foreach ($analysis['vuetifyComponents'] as $vc) {
                $output .= "    {$vc}\n";
            }
        }

        return $output;
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
