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

#[Name('get-vue-component-tree')]
#[Title('Get Vue Component Tree')]
#[Description('Escanea archivos .vue en resources/js/ y lista dependencias (imports). Default: Pages/V2. También acepta: Components/V2, Pages, Components.')]
#[IsReadOnly]
class GetVueComponentTreeTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string('Subdirectorio dentro de resources/js/ a escanear (default: Pages/V2)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $subPath = $request->string('path') ?: 'Pages/V2';

        try {
            $basePath = resource_path("js/{$subPath}");

            if (! is_dir($basePath)) {
                $this->audit($request, 'dev', 'get-vue-component-tree', ['path' => $subPath], false, "Directorio no encontrado: {$basePath}", $this->elapsed($startTime));

                return Response::error("Directorio no encontrado: resources/js/{$subPath}");
            }

            $files = [];
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($basePath, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $file) {
                /** @var SplFileInfo $file */
                if ($file->isFile() && $file->getExtension() === 'vue') {
                    $relativePath = str_replace($basePath . '/', '', $file->getPathname());
                    $content = file_get_contents($file->getPathname());

                    // Extract imports
                    $imports = [];
                    if (preg_match_all('/import\s+(?:.+?\s+from\s+)?[\'"](.+?)[\'"]/', $content, $matches)) {
                        $imports = $matches[1];
                    }

                    // Categorize imports
                    $componentImports = [];
                    $libraryImports = [];
                    $composableImports = [];

                    foreach ($imports as $imp) {
                        if (str_contains($imp, '@/Components') || str_contains($imp, '../Components') || str_contains($imp, './Components')) {
                            $componentImports[] = $imp;
                        } elseif (str_contains($imp, '@/composables') || str_contains($imp, 'use')) {
                            $composableImports[] = $imp;
                        } else {
                            $libraryImports[] = $imp;
                        }
                    }

                    // Count lines in sections
                    $templateLines = 0;
                    $scriptLines = 0;
                    if (preg_match('/<template>(.*?)<\/template>/s', $content, $m)) {
                        $templateLines = substr_count($m[1], "\n") + 1;
                    }
                    if (preg_match('/<script[^>]*>(.*?)<\/script>/s', $content, $m)) {
                        $scriptLines = substr_count($m[1], "\n") + 1;
                    }

                    $files[] = [
                        'path' => $relativePath,
                        'components' => $componentImports,
                        'libraries' => $libraryImports,
                        'composables' => $composableImports,
                        'templateLines' => $templateLines,
                        'scriptLines' => $scriptLines,
                    ];
                }
            }

            // Sort by path
            usort($files, fn ($a, $b) => strcmp($a['path'], $b['path']));

            // Build output
            $output = "--- Vue Component Tree: resources/js/{$subPath} ---\n";
            $output .= 'Archivos .vue encontrados: ' . count($files) . "\n\n";

            foreach ($files as $file) {
                $output .= "{$file['path']} (template: {$file['templateLines']}L, script: {$file['scriptLines']}L)\n";

                if (! empty($file['components'])) {
                    foreach ($file['components'] as $comp) {
                        $output .= "  [component] {$comp}\n";
                    }
                }
                if (! empty($file['composables'])) {
                    foreach ($file['composables'] as $comp) {
                        $output .= "  [composable] {$comp}\n";
                    }
                }
                if (! empty($file['libraries'])) {
                    foreach ($file['libraries'] as $lib) {
                        $output .= "  [library]   {$lib}\n";
                    }
                }

                $output .= "\n";
            }

            $this->audit($request, 'dev', 'get-vue-component-tree', ['path' => $subPath], true, null, $this->elapsed($startTime));

            return Response::text($output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-vue-component-tree', ['path' => $subPath], $e, $this->elapsed($startTime), "Error escaneando componentes");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
