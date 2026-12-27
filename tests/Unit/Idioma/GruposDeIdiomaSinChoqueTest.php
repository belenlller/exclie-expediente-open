<?php

namespace Tests\Unit\Idioma;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Un grupo de lang/<idioma>/<grupo>.php no puede llamarse como una frase de una sola palabra que alguna pantalla traduce.
 * El disco de macOS no distingue mayúsculas: con lang/es/receta.php, `__('Receta')` carga
 * el archivo entero, regresa un arreglo y la página pública da 500.
 */
class GruposDeIdiomaSinChoqueTest extends TestCase
{
    public function test_ninguna_frase_de_una_palabra_se_llama_como_un_grupo(): void
    {
        $raiz = dirname(__DIR__, 3);
        $grupos = [];
        foreach ((new Finder)->files()->in($raiz.'/lang')->name('*.php')->depth(1) as $archivo) {
            $grupos[strtolower($archivo->getBasename('.php'))] = true;
        }
        $this->assertArrayHasKey('atributos', $grupos);

        $choques = [];
        $carpetas = [$raiz.'/app', $raiz.'/resources/views', $raiz.'/routes'];
        foreach ((new Finder)->files()->in($carpetas)->name('*.php') as $archivo) {
            preg_match_all('/(?:__|\btrans|@lang|\btrans_choice|Lang::get)\(\s*[\'"]([\pL_-]+)[\'"]/u', $archivo->getContents(), $m);
            foreach ($m[1] as $frase) {
                if (isset($grupos[mb_strtolower($frase)])) {
                    $choques[] = "{$frase} ({$archivo->getRelativePathname()})";
                }
            }
        }

        $this->assertSame([], $choques, 'Cambia el nombre del grupo de lang/ (no la frase de la pantalla).');
    }
}
