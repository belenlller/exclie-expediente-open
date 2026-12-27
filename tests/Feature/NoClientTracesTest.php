<?php

namespace Tests\Feature;

use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ClientTraces;
use Tests\TestCase;

/**
 * NINGÚN RASTRO DE CLIENTES REALES EN EL PRODUCTO.
 *
 * En el repositorio no puede quedar el nombre de ningún médico usuario, cliente ni prospecto, sus
 * sedes, convenios, direcciones o datos fiscales, ni nombres de personas del equipo, servidores o rutas
 * internas. Falla en cuanto reaparece uno, en
 * el contenido o en el nombre de un archivo, en cualquier carpeta del repositorio (también en tests/).
 *
 * La lista no está aquí en claro: son huellas (Tests\Support\ClientTraces). Para agregar un término,
 * `php tools/rastros/huella.php completo "Nombre"` y pegar la huella en ClientTraces.
 *
 * Dos excepciones, a propósito: las líneas de aviso de derechos de autor («Copyright (C) 2026 Titular»), que nombran al
 * titular, y el enlace del README al repositorio de las piezas de Japón, que lleva su cuenta. Fuera de ahí sigue prohibido.
 */
class NoClientTracesTest extends TestCase
{
    /** Carpetas y archivos que no se revisan: dependencias, compilados y datos locales. */
    private const EXCLUIDAS = ['.git', 'vendor', 'node_modules', 'storage', 'bootstrap/cache', 'public/build',
        '.phpunit.result.cache', '.phpunit.cache'];

    /** Catálogos oficiales copiados tal cual de su fuente que no se revisan (hoy ninguno). */
    private const CATALOGOS_OFICIALES = [];

    /** Línea de aviso de derechos de autor: se vacía antes de buscar (conserva la numeración). */
    private const AVISO_DE_DERECHOS = '/^Copyright \(C\) \d{4}(?:-\d{4})? [^\n]*$/m';

    /** Enlace del README al repositorio hermano (solo esa dirección y solo en ese archivo). */
    private const ENLACE_DEL_README = '#https://github\.com/[a-z0-9-]+/exclie-japan-open(?=[)\s])#';

    /** Binarios: solo se revisa su nombre. */
    private const BINARIOS = ['png', 'jpg', 'jpeg', 'gif', 'ico', 'webp', 'ttf', 'otf', 'woff', 'woff2', 'wasm', 'sqlite', 'zip', 'pdf', 'xlsx'];

    public function test_no_reaparecen_nombres_ni_datos_de_clientes(): void
    {
        $hallazgos = [];

        foreach ($this->archivos() as $relativo => $ruta) {
            foreach (ClientTraces::find($relativo) as $h) {
                $hallazgos[] = "{$relativo} (nombre del archivo): {$h}";
            }
            if (in_array(strtolower(pathinfo($relativo, PATHINFO_EXTENSION)), self::BINARIOS, true)
                || in_array($relativo, self::CATALOGOS_OFICIALES, true)) {
                continue;
            }
            $contenido = (string) preg_replace(self::AVISO_DE_DERECHOS, '', (string) file_get_contents($ruta));
            if ($relativo === 'README.md') {
                $contenido = (string) preg_replace(self::ENLACE_DEL_README, '', $contenido);
            }
            foreach (ClientTraces::find($contenido) as $h) {
                $hallazgos[] = "{$relativo}, {$h}";
            }
        }

        $this->assertSame([], $hallazgos, implode("\n", array_merge(
            ['Reapareció un rastro de clientes reales:'],
            array_map(fn ($h) => "  · {$h}", $hallazgos),
            ['',
                'Usa datos ficticios y evidentes en los seeders, las pruebas y los comentarios (médicos y',
                'pacientes de demostración, cuentas *@ejemplo.test o *@exclie.test, dominios .test).'],
        )));
    }

    public function test_no_hay_logotipos_de_clientes_en_public(): void
    {
        $imagenes = [];
        foreach ($this->archivos() as $relativo => $ruta) {
            if (! str_starts_with($relativo, 'public/')) {
                continue;
            }
            $nombre = basename($relativo);
            if (preg_match('/membrete/i', $nombre) || ClientTraces::find($nombre) !== []) {
                $imagenes[] = $relativo;
            }
        }

        $this->assertSame([], $imagenes);
    }

    public function test_la_huella_encuentra_un_termino_aunque_cambie_la_forma_de_escribirlo(): void
    {
        // Comprueba el detector con un término ficticio (no está en la lista): la normalización debe
        // dar la misma forma para todas las variantes, y una huella ajena no debe coincidir.
        $base = ClientTraces::normalize('Clínica Ficticia Norte');
        foreach (['clinica-ficticia-norte', 'ClinicaFicticiaNorte', 'CLÍNICA  FICTICIA NORTE', 'clinica_ficticia_norte'] as $variante) {
            $this->assertSame($base, ClientTraces::normalize($variante), $variante);
        }
        $this->assertSame(ClientTraces::fingerprint('Clínica Ficticia Norte'), ClientTraces::fingerprint('clinica ficticia-norte'));
        $this->assertSame([], ClientTraces::find('Clínica Ficticia Norte en una nota de prueba'));
    }

    /** @return array<string, string> ruta relativa => ruta absoluta */
    private function archivos(): array
    {
        $raiz = base_path();
        $relativa = fn (\SplFileInfo $f): string => str_replace(DIRECTORY_SEPARATOR, '/', substr($f->getPathname(), strlen($raiz) + 1));
        // Poda carpetas enteras (vendor, node_modules...) sin recorrerlas.
        $filtro = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($raiz, RecursiveDirectoryIterator::SKIP_DOTS),
            fn (\SplFileInfo $f): bool => ! in_array($relativa($f), self::EXCLUIDAS, true),
        );
        $lista = [];
        foreach (new RecursiveIteratorIterator($filtro) as $archivo) {
            $relativo = $relativa($archivo);
            if ($relativo === '.env' || str_starts_with($relativo, 'database/') && str_ends_with($relativo, '.sqlite')) {
                continue;
            }
            $lista[$relativo] = $archivo->getPathname();
        }
        ksort($lista);

        return $lista;
    }
}
