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
use Symfony\Component\Finder\Finder;

#[Name('search-code')]
#[Title('Search Code')]
#[Description('Busca texto en el codebase. Excluye automáticamente: .env, storage/, vendor/, node_modules/, .git/, public/build/. Soporta búsqueda por extensión.')]
#[IsReadOnly]
class SearchCodeTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string('Texto o patrón a buscar'),
            'path' => $schema->string('Subdirectorio relativo al proyecto (default: app)'),
            'extension' => $schema->string('Extensión de archivos a buscar: php, vue, js, ts, css (default: php)'),
            'max_results' => $schema->integer('Máximo de resultados a retornar (default: 50)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $query = trim($request->string('query'));
        $path = $request->string('path') ?: 'app';
        $extension = $request->string('extension') ?: 'php';
        $maxResults = $request->integer('max_results') ?: 50;

        if (! $query) {
            $this->audit($request, 'dev', 'search-code', compact('query', 'path', 'extension'), false, 'Query vacío', $this->elapsed($startTime));

            return Response::error('Se requiere un texto de búsqueda.');
        }

        try {
            $searchPath = base_path($path);

            if (! is_dir($searchPath)) {
                $this->audit($request, 'dev', 'search-code', compact('query', 'path', 'extension'), false, "Directorio no encontrado: {$path}", $this->elapsed($startTime));

                return Response::error("Directorio no encontrado: {$path}");
            }

            $finder = new Finder();
            $finder->files()
                ->in($searchPath)
                ->name("*.{$extension}")
                ->exclude(['vendor', 'node_modules', '.git', 'storage', 'public/build'])
                ->notName('.env')
                ->notName('.env.*');

            $results = [];
            $totalMatches = 0;

            foreach ($finder as $file) {
                if (count($results) >= $maxResults) {
                    break;
                }

                $content = $file->getContents();
                $lines = explode("\n", $content);
                $fileMatches = [];

                foreach ($lines as $lineNum => $line) {
                    if (stripos($line, $query) !== false) {
                        $fileMatches[] = [
                            'line' => $lineNum + 1,
                            'content' => trim($line),
                        ];
                        $totalMatches++;
                    }
                }

                if (! empty($fileMatches)) {
                    $relativePath = str_replace(base_path() . '/', '', $file->getPathname());
                    $results[] = [
                        'file' => $relativePath,
                        'matches' => $fileMatches,
                    ];
                }
            }

            // Build output
            $output = "--- Búsqueda: \"{$query}\" ---\n";
            $output .= "Ruta: {$path} | Extensión: .{$extension} | Resultados: " . count($results) . " archivos, {$totalMatches} coincidencias\n\n";

            if (empty($results)) {
                $output .= "No se encontraron coincidencias.\n";
            } else {
                foreach ($results as $result) {
                    $output .= "{$result['file']}\n";
                    foreach ($result['matches'] as $match) {
                        $truncated = mb_strlen($match['content']) > 150
                            ? mb_substr($match['content'], 0, 150) . '...'
                            : $match['content'];
                        $output .= "  L{$match['line']}: {$truncated}\n";
                    }
                    $output .= "\n";
                }

                if (count($results) >= $maxResults) {
                    $output .= "(Resultados truncados a {$maxResults} archivos. Usa max_results para ver más.)\n";
                }
            }

            $this->audit($request, 'dev', 'search-code', compact('query', 'path', 'extension', 'maxResults'), true, null, $this->elapsed($startTime));

            return Response::text($output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'search-code', compact('query', 'path', 'extension'), $e, $this->elapsed($startTime), "Error en búsqueda");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
