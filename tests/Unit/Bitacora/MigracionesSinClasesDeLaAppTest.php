<?php

namespace Tests\Unit\Bitacora;

use PHPUnit\Framework\TestCase;

/**
 * El despliegue corre las migraciones ANTES de copiar el código nuevo (desplegar-emr.sh, paso «migrar»): una migración
 * que usa una clase de la aplicación falla con «Class not found» o usa la versión vieja de la clase. Ninguna migración
 * nueva puede depender de `App\`. Las tres de abajo son anteriores a esta regla (catálogos de modelos de IA) y se
 * dejan como están. Prueba pura, sin base de datos.
 */
class MigracionesSinClasesDeLaAppTest extends TestCase
{
    private const ANTERIORES_A_LA_REGLA = [
        '2026_04_14_042627_add_gemini3_models_to_ai_models.php',
        '2026_05_21_130949_add_gemini35_models_to_ai_models.php',
        '2026_06_08_202115_add_medgemma_radiology_model.php',
    ];

    public function test_ninguna_migracion_nueva_usa_clases_de_la_aplicacion(): void
    {
        $malas = [];
        foreach (glob(dirname(__DIR__, 3).'/database/migrations/*.php') as $archivo) {
            $nombre = basename($archivo);
            if (in_array($nombre, self::ANTERIORES_A_LA_REGLA, true)) {
                continue;
            }
            $codigo = '';
            foreach (token_get_all((string) file_get_contents($archivo)) as $t) {
                if (! is_array($t) || ! in_array($t[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                    $codigo .= is_array($t) ? $t[1] : $t;
                }
            }
            if (preg_match('/(^|[^\\w\\\\])\\\\?App\\\\/m', $codigo)) {
                $malas[] = $nombre;
            }
        }

        $this->assertSame([], $malas, 'Migraciones que usan clases de App\\ (corren antes de que llegue el código nuevo).');
    }
}
