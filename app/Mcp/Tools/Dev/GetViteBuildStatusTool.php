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

#[Name('get-vite-build-status')]
#[Title('Get Vite Build Status')]
#[Description('Verifica el estado del build de Vite: existencia del manifest, fecha de modificación, tamaño y número de entries.')]
#[IsReadOnly]
class GetViteBuildStatusTool extends Tool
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
            $manifestPath = public_path('build/manifest.json');
            $buildDir = public_path('build');

            $output = "--- Estado del Build de Vite ---\n\n";

            if (! file_exists($manifestPath)) {
                $output .= "Estado: NO HAY BUILD\n";
                $output .= "El archivo public/build/manifest.json no existe.\n";
                $output .= "Ejecuta 'npm run build' para generar el build de producción.\n";

                // Check if Vite dev server might be running
                $hotFile = public_path('hot');
                if (file_exists($hotFile)) {
                    $hotContent = trim(file_get_contents($hotFile));
                    $output .= "\nVite Dev Server detectado (archivo hot): {$hotContent}\n";
                }

                $this->audit($request, 'dev', 'get-vite-build-status', [], true, null, $this->elapsed($startTime));

                return Response::text($output);
            }

            // Manifest exists
            $manifestContent = file_get_contents($manifestPath);
            $manifest = json_decode($manifestContent, true);
            $manifestSize = filesize($manifestPath);
            $manifestModified = date('Y-m-d H:i:s', filemtime($manifestPath));

            $output .= "Estado: BUILD EXISTE\n";
            $output .= "Manifest: public/build/manifest.json\n";
            $output .= "Modificado: {$manifestModified}\n";
            $output .= "Tamaño: " . number_format($manifestSize / 1024, 1) . " KB\n";

            if (is_array($manifest)) {
                $entryCount = count($manifest);
                $output .= "Entries: {$entryCount}\n\n";

                // List entries with their output files
                $output .= "Entries del manifest:\n";
                foreach ($manifest as $key => $entry) {
                    $file = $entry['file'] ?? '-';
                    $isEntry = isset($entry['isEntry']) && $entry['isEntry'] ? ' [ENTRY]' : '';
                    $css = isset($entry['css']) ? ' +' . count($entry['css']) . ' CSS' : '';
                    $output .= "  {$key}\n";
                    $output .= "    -> {$file}{$isEntry}{$css}\n";
                }
            }

            // Check build directory size
            if (is_dir($buildDir)) {
                $totalSize = 0;
                $fileCount = 0;
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($buildDir, \RecursiveDirectoryIterator::SKIP_DOTS)
                );
                foreach ($iterator as $file) {
                    if ($file->isFile()) {
                        $totalSize += $file->getSize();
                        $fileCount++;
                    }
                }
                $output .= "\nDirectorio build/:\n";
                $output .= "  Archivos: {$fileCount}\n";
                $output .= '  Tamaño total: ' . number_format($totalSize / 1024 / 1024, 2) . " MB\n";
            }

            // Check hot file (Vite dev server)
            $hotFile = public_path('hot');
            if (file_exists($hotFile)) {
                $output .= "\nNota: Vite Dev Server activo (archivo hot encontrado)\n";
            }

            $this->audit($request, 'dev', 'get-vite-build-status', [], true, null, $this->elapsed($startTime));

            return Response::text($output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-vite-build-status', [], $e, $this->elapsed($startTime), "Error verificando build status");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
