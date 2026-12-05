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
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

#[Name('get-primevue-audit')]
#[Title('Get PrimeVue Audit')]
#[Description('Audita archivos V2 para detectar imports de PrimeVue que NO deberían estar en V2 (V2 usa Vuetify, no PrimeVue). Escanea Pages/V2/ y Components/V2/.')]
#[IsReadOnly]
class GetPrimevueAuditTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);

        try {
            $dirsToScan = [
                'Pages/V2' => resource_path('js/Pages/V2'),
                'Components/V2' => resource_path('js/Components/V2'),
            ];

            $violations = [];
            $totalFiles = 0;

            foreach ($dirsToScan as $label => $dir) {
                if (! is_dir($dir)) {
                    continue;
                }

                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
                );

                foreach ($iterator as $file) {
                    /** @var SplFileInfo $file */
                    if (! $file->isFile()) {
                        continue;
                    }
                    if (! in_array($file->getExtension(), ['vue', 'js', 'ts'], true)) {
                        continue;
                    }

                    $totalFiles++;
                    $content = file_get_contents($file->getPathname());
                    $relativePath = str_replace(resource_path('js') . '/', '', $file->getPathname());

                    $fileViolations = [];

                    // Check for PrimeVue imports
                    if (preg_match_all('/import\s+.+?\s+from\s+[\'"]primevue\/([^"\']+)[\'"]/', $content, $matches, PREG_SET_ORDER)) {
                        foreach ($matches as $match) {
                            $fileViolations[] = [
                                'type' => 'import',
                                'component' => $match[1],
                                'line' => $this->findLineNumber($content, $match[0]),
                            ];
                        }
                    }

                    // Check for PrimeVue component usage in template (common PrimeVue components)
                    $primeVueComponents = [
                        'DataTable', 'Column', 'InputText', 'Dropdown', 'Calendar',
                        'Dialog', 'Toast', 'ConfirmDialog', 'Sidebar', 'TabView',
                        'TabPanel', 'Accordion', 'AccordionTab', 'FileUpload',
                        'Paginator', 'MultiSelect', 'AutoComplete', 'Chips',
                        'InputNumber', 'InputSwitch', 'RadioButton', 'Checkbox',
                        'Textarea', 'Password', 'Skeleton', 'ProgressBar',
                        'ProgressSpinner', 'Badge', 'Tag', 'Avatar', 'Divider',
                        'Splitter', 'SplitterPanel', 'ScrollPanel', 'Panel',
                        'Fieldset', 'Card', 'Toolbar', 'Menu', 'Menubar',
                        'TieredMenu', 'ContextMenu', 'Steps', 'Breadcrumb',
                    ];

                    // Only check for primevue/ path imports, not component usage
                    // (component names could overlap with custom components)
                    if (preg_match_all('/[\'"]primevue\/[^"\']+[\'"]/', $content, $pathMatches)) {
                        // Already captured above
                    }

                    // Check for @primevue imports
                    if (preg_match_all('/import\s+.+?\s+from\s+[\'"]@primevue\/([^"\']+)[\'"]/', $content, $matches, PREG_SET_ORDER)) {
                        foreach ($matches as $match) {
                            $fileViolations[] = [
                                'type' => 'import (@primevue)',
                                'component' => $match[1],
                                'line' => $this->findLineNumber($content, $match[0]),
                            ];
                        }
                    }

                    // Check for PrimeVue service imports (useToast, useConfirm, etc.)
                    if (preg_match_all('/import\s+\{\s*(useToast|useConfirm|useDialog|usePrimeVue)\s*\}\s+from\s+[\'"]primevue/', $content, $matches, PREG_SET_ORDER)) {
                        foreach ($matches as $match) {
                            $fileViolations[] = [
                                'type' => 'service',
                                'component' => $match[1],
                                'line' => $this->findLineNumber($content, $match[0]),
                            ];
                        }
                    }

                    if (! empty($fileViolations)) {
                        $violations[] = [
                            'file' => $relativePath,
                            'violations' => $fileViolations,
                        ];
                    }
                }
            }

            // Build output
            $output = "--- Auditoría PrimeVue en V2 ---\n";
            $output .= "Archivos escaneados: {$totalFiles}\n";
            $output .= 'Archivos con violaciones: ' . count($violations) . "\n\n";

            if (empty($violations)) {
                $output .= "LIMPIO: No se encontraron imports de PrimeVue en archivos V2.\n";
                $output .= "V2 usa correctamente solo Vuetify.\n";
            } else {
                $output .= "VIOLACIONES ENCONTRADAS:\n";
                $output .= "V2 debe usar Vuetify, NO PrimeVue. Los siguientes archivos necesitan corrección:\n\n";

                $totalViolations = 0;
                foreach ($violations as $v) {
                    $output .= "{$v['file']}\n";
                    foreach ($v['violations'] as $viol) {
                        $output .= "  L{$viol['line']}: [{$viol['type']}] {$viol['component']}\n";
                        $totalViolations++;
                    }
                    $output .= "\n";
                }

                $output .= "Total de violaciones: {$totalViolations}\n";
                $output .= "\nAcción requerida: Reemplazar imports de PrimeVue por equivalentes de Vuetify.\n";
            }

            $this->audit($request, 'dev', 'get-primevue-audit', [], true, null, $this->elapsed($startTime));

            return Response::text($output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-primevue-audit', [], $e, $this->elapsed($startTime), "Error en auditoría PrimeVue");
        }
    }

    private function findLineNumber(string $content, string $needle): int
    {
        $pos = strpos($content, $needle);
        if ($pos === false) {
            return 0;
        }

        return substr_count($content, "\n", 0, $pos) + 1;
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
