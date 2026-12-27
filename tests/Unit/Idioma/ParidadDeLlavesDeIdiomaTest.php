<?php

namespace Tests\Unit\Idioma;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Paridad de llaves entre los archivos de idioma del servidor.
 *
 * - lang/es/*.php es la referencia: lang/ja y lang/en deben tener exactamente las mismas llaves, en todos los niveles
 *   (incluidos attributes y custom).
 * - passwords.php y pagination.php no existen en lang/es; su referencia es el archivo del framework en inglés.
 * - Cada mensaje conserva los mismos marcadores (:attribute, :other, :min…) que su par de referencia, para que el
 *   validador pueda sustituirlos.
 * - Los archivos japoneses dicen que son traducción con IA en mejora continua.
 */
class ParidadDeLlavesDeIdiomaTest extends TestCase
{
    private const IDIOMAS = ['ja', 'en'];

    // atributos: nombres de campo de los formularios (ValidadorEnUnIdioma). demo_japon y demo_soluciones: páginas de demostración.
    private const ARCHIVOS_DEL_SERVIDOR = ['validation', 'auth', 'passwords', 'pagination', 'atributos', 'demo_japon', 'demo_soluciones'];

    /** Los de arriba más los de cada solución de muestra (lang/es/demo_solucion_*.php): entran solos. */
    private static function archivos(): array
    {
        return [...self::ARCHIVOS_DEL_SERVIDOR, ...array_map(fn (string $f): string => basename($f, '.php'), glob(self::raiz().'/lang/es/demo_solucion_*.php'))];
    }

    private const AVISO_JA = '日本語はAI翻訳で、継続的に改善しています。';

    private static function raiz(): string
    {
        return dirname(__DIR__, 3);
    }

    /** Archivo de referencia: el de lang/es si existe; si no, el del framework en inglés. */
    private static function referencia(string $archivo): string
    {
        $es = self::raiz()."/lang/es/{$archivo}.php";

        return is_file($es)
            ? $es
            : self::raiz()."/vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$archivo}.php";
    }

    /** @return array<string, string> llave con puntos => mensaje */
    private static function aplanar(array $arreglo, string $prefijo = ''): array
    {
        $plano = [];
        foreach ($arreglo as $llave => $valor) {
            $ruta = $prefijo === '' ? (string) $llave : "{$prefijo}.{$llave}";
            if (is_array($valor)) {
                $plano += self::aplanar($valor, $ruta);
            } else {
                $plano[$ruta] = (string) $valor;
            }
        }

        return $plano;
    }

    /** @return list<string> */
    private static function marcadores(string $mensaje): array
    {
        preg_match_all('/:([a-z_]+)/', $mensaje, $m);
        $unicos = array_values(array_unique($m[1]));
        sort($unicos);

        return $unicos;
    }

    public static function pares(): array
    {
        $casos = [];
        foreach (self::IDIOMAS as $idioma) {
            foreach (self::archivos() as $archivo) {
                $casos["{$idioma}/{$archivo}"] = [$idioma, $archivo];
            }
        }

        return $casos;
    }

    #[DataProvider('pares')]
    public function test_cada_idioma_tiene_las_mismas_llaves_que_su_referencia(string $idioma, string $archivo): void
    {
        $ruta = self::raiz()."/lang/{$idioma}/{$archivo}.php";
        $this->assertFileExists($ruta);

        $traducido = self::aplanar(require $ruta);
        $referencia = self::aplanar(require self::referencia($archivo));

        $this->assertSame([], array_values(array_diff(array_keys($referencia), array_keys($traducido))),
            "Faltan llaves en lang/{$idioma}/{$archivo}.php");
        $this->assertSame([], array_values(array_diff(array_keys($traducido), array_keys($referencia))),
            "Sobran llaves en lang/{$idioma}/{$archivo}.php");
    }

    #[DataProvider('pares')]
    public function test_cada_mensaje_conserva_los_marcadores_de_su_referencia(string $idioma, string $archivo): void
    {
        $traducido = self::aplanar(require self::raiz()."/lang/{$idioma}/{$archivo}.php");
        $referencia = self::aplanar(require self::referencia($archivo));

        foreach ($referencia as $llave => $mensaje) {
            if (str_starts_with($llave, 'attributes.') || str_starts_with($llave, 'custom.')) {
                continue; // nombres de campo y ejemplo de Laravel, sin marcadores
            }
            $this->assertSame(self::marcadores($mensaje), self::marcadores($traducido[$llave] ?? ''),
                "Marcadores distintos en lang/{$idioma}/{$archivo}.php: {$llave}");
            $this->assertNotSame('', trim($traducido[$llave] ?? ''), "Mensaje vacío en {$idioma}: {$llave}");
        }
    }

    public function test_los_archivos_japoneses_dicen_que_son_traduccion_con_ia(): void
    {
        foreach (self::archivos() as $archivo) {
            $texto = (string) file_get_contents(self::raiz()."/lang/ja/{$archivo}.php");
            $this->assertStringContainsString(self::AVISO_JA, $texto, "lang/ja/{$archivo}.php");
        }
    }

    public function test_la_paridad_tambien_cubre_cualquier_archivo_nuevo_de_lang_es(): void
    {
        // Si mañana se agrega lang/es/<otro>.php, esta prueba obliga a decidir si ja y en lo necesitan.
        $enEspanol = array_map(fn ($f) => basename($f, '.php'), glob(self::raiz().'/lang/es/*.php'));
        $this->assertSame([], array_values(array_diff($enEspanol, self::archivos())));
    }
}
