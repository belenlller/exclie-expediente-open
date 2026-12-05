<?php

namespace Tests\Feature\Clinical;

use App\Models\Dermatome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Blinda el contrato entre la geometría clínica y el catálogo.
 *
 * Los polígonos los genera `tools/dermatomes/build_dermatome_svg.py`. Si
 * alguien edita la anatomía y se le cae una metámera (o inventa un código), la
 * detección dejaría de funcionar EN SILENCIO para esa zona: el médico haría
 * clic y el sistema no sabría a qué corresponde. Estas pruebas convierten ese
 * fallo silencioso en un test rojo.
 */
class DermatomeSvgCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const VISTAS = [
        'male-anterior', 'male-posterior',
        'female-anterior', 'female-posterior',
    ];

    /** Un objetivo de clic por debajo de esto es incómodo con el ratón. */
    private const AREA_MINIMA = 600;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);

        // El catálogo llega por seeder (no por migración): con RefreshDatabase
        // la tabla queda vacía y las aserciones pasarían en falso.
        $this->seed(\Database\Seeders\DermatomesSeeder::class);
    }

    private function mapa(string $vista): array
    {
        $path = public_path("anatomy/regions/{$vista}.json");
        $this->assertFileExists($path, "Falta la geometría {$vista}.json — regenera con build_dermatome_svg.py");

        return json_decode(file_get_contents($path), true);
    }

    private function codigos(string $vista): array
    {
        return array_values(array_unique(array_column($this->mapa($vista)['regions'], 'code')));
    }

    public function test_toda_region_del_mapa_existe_en_el_catalogo(): void
    {
        $catalogo = Dermatome::pluck('code')->all();
        $this->assertNotEmpty($catalogo);

        foreach (self::VISTAS as $vista) {
            $huerfanos = array_diff($this->codigos($vista), $catalogo);
            $this->assertEmpty($huerfanos, "{$vista}: códigos que no existen en el catálogo: ".implode(', ', $huerfanos));
        }
    }

    public function test_todo_codigo_del_catalogo_es_alcanzable_en_alguna_vista(): void
    {
        $cubiertos = [];
        foreach (self::VISTAS as $vista) {
            $cubiertos = array_merge($cubiertos, $this->codigos($vista));
        }

        $inalcanzables = array_diff(Dermatome::pluck('code')->all(), array_unique($cubiertos));
        $this->assertEmpty($inalcanzables, 'Dermatomas que ninguna vista permite marcar: '.implode(', ', $inalcanzables));
    }

    public function test_cada_region_es_clickeable_y_tiene_geometria_valida(): void
    {
        foreach (self::VISTAS as $vista) {
            foreach ($this->mapa($vista)['regions'] as $r) {
                $this->assertGreaterThanOrEqual(
                    self::AREA_MINIMA,
                    $r['area'],
                    "{$vista}/{$r['uid']}: área {$r['area']} px² — demasiado fina para clickear con el ratón."
                );

                // Polilíneas puras (M/L/Z): PHP las rellena con imagefilledpolygon
                // sin necesitar un rasterizador de SVG.
                $this->assertMatchesRegularExpression('/^M [\d.,\- L]+ Z$/', $r['d'], "{$vista}/{$r['uid']}: path no es polilínea pura");
                $this->assertGreaterThanOrEqual(4, substr_count($r['d'], 'L'), "{$vista}/{$r['uid']}: muy pocos vértices");
                $this->assertCount(2, $r['centroid']);
            }
        }
    }

    public function test_las_regiones_llevan_lateralidad_para_prellenar_la_marca(): void
    {
        // Partir en la línea media es lo que habilita left_anterior / right_posterior,
        // los 4 valores del enum `side` que la UI anterior no podía alcanzar.
        foreach (self::VISTAS as $vista) {
            $lados = array_unique(array_column($this->mapa($vista)['regions'], 'bodySide'));
            sort($lados);

            $this->assertContains('left', $lados, "{$vista}: sin regiones del lado izquierdo");
            $this->assertContains('right', $lados, "{$vista}: sin regiones del lado derecho");
            $this->assertEmpty(array_diff($lados, ['left', 'right', 'center']), "{$vista}: lateralidad desconocida");
        }
    }

    public function test_la_geometria_es_ligera_y_comparte_viewbox(): void
    {
        foreach (self::VISTAS as $vista) {
            $mapa = $this->mapa($vista);

            // Ambas capas (ráster y vectorial) deben compartir sistema de
            // coordenadas, o el overlay no encaja sobre la figura.
            $this->assertSame([0, 0, 420, 980], $mapa['viewBox'], "{$vista}: viewBox distinto");

            $kb = filesize(public_path("anatomy/regions/{$vista}.json")) / 1024;
            $this->assertLessThan(80, $kb, "{$vista}: {$kb} KB — la geometría no debería pesar tanto");
        }
    }

    public function test_los_colores_del_catalogo_estan_poblados_para_la_leyenda(): void
    {
        $this->assertSame(0, Dermatome::whereNull('fill_color')->count());
    }
}
