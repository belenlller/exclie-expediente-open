<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Cada `route('nombre')` literal del frontend (todo `resources/js`) debe existir en Laravel: si no,
 * Ziggy lanza error en el navegador antes de hacer la petición (caso Diagnósticos, recorrido
 * 2026-11-28). Lee cada archivo completo, así que también ve llamadas partidas en varias líneas.
 * No puede revisar nombres armados en tiempo de ejecución (`route(`x.${y}`)`, `route(variable)`).
 */
class FrontendRouteNamesTest extends TestCase
{
    /**
     * Nombres que hoy no existen y que no son un error claro de nombre: quedan anotados para
     * decidirse aparte. Si alguno se arregla o se borra, hay que quitarlo de aquí.
     *
     * @var array<string, string>
     */
    private const PENDING = [
        // Settings/* es de otra rama; la pantalla duplicada de Idioma y Región.
        'resources/js/Pages/V2/Settings/RegionLanguage.vue|settings.region-language.update' => 'sin ruta de guardado',
        // Componente que nadie importa; la ruta de historia psicológica no existe.
        'resources/js/Pages/V2/Psychology/Partials/HistoryForm.vue|clinical.psychology.history.store' => 'componente sin uso',
        // El resource de médicos está comentado en routes/web.php desde el primer commit.
        'resources/js/Pages/V2/Clinical/Doctors/Index.vue|clinical.doctors.store' => 'resource comentado',
        'resources/js/Pages/V2/Clinical/Doctors/Index.vue|clinical.doctors.update' => 'resource comentado',
        'resources/js/Pages/V2/Clinical/Doctors/Index.vue|clinical.doctors.destroy' => 'resource comentado',
    ];

    /**
     * @return array<int, array{0: string, 1: int}>  [nombre, línea]
     */
    public static function routeCalls(string $source): array
    {
        // \s también cruza saltos de línea: route(\n  'nombre') cuenta.
        preg_match_all('/\broute\(\s*[\'"]([A-Za-z0-9_.\-]+)[\'"]/', $source, $m, PREG_OFFSET_CAPTURE);

        return array_map(
            fn ($hit) => [$hit[0], substr_count(substr($source, 0, $hit[1]), "\n") + 1],
            $m[1]
        );
    }

    public function test_detecta_llamadas_partidas_en_varias_lineas(): void
    {
        $src = "const a = route('uno.dos')\nconst b = route(\n    'tres.cuatro',\n    id)\nconst c = route(`dinamica.\${x}`)";

        $this->assertSame([['uno.dos', 1], ['tres.cuatro', 3]], self::routeCalls($src));
    }

    public function test_los_nombres_de_ruta_del_frontend_existen(): void
    {
        $base = base_path();
        $missing = [];
        $seenPending = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base.'/resources/js', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! in_array($file->getExtension(), ['vue', 'js', 'ts'], true)) {
                continue;
            }
            $relative = ltrim(str_replace($base, '', $file->getPathname()), '/');
            foreach (self::routeCalls(file_get_contents($file->getPathname())) as [$name, $line]) {
                if (Route::has($name)) {
                    continue;
                }
                $key = $relative.'|'.$name;
                if (isset(self::PENDING[$key])) {
                    $seenPending[$key] = true;

                    continue;
                }
                $missing[] = $relative.':'.$line.' '.$name;
            }
        }

        $this->assertSame([], $missing, "Nombres de ruta que no existen:\n".implode("\n", $missing));
        $this->assertSame(
            [],
            array_values(array_diff(array_keys(self::PENDING), array_keys($seenPending))),
            'Pendientes que ya no aparecen: quítalos de PENDING.'
        );
    }

    public function test_el_buscador_de_diagnosticos_usa_la_ruta_del_grupo_clinico(): void
    {
        $vue = file_get_contents(base_path('resources/js/Pages/V2/Clinical/Diagnoses/Index.vue'));

        $this->assertTrue(Route::has('clinical.medical-catalogs.search'));
        $this->assertFalse(Route::has('medical-catalogs.search'));
        $this->assertStringContainsString("route('clinical.medical-catalogs.search')", $vue);
        $this->assertStringContainsString("route('clinical.medical-catalogs.store')", $vue);
        // El controlador responde { results, ... }, no un arreglo.
        $this->assertStringContainsString('response.data?.results', $vue);
    }
}
