<?php

namespace Tests\Unit\Security;

use PHPUnit\Framework\TestCase;

/**
 * Verificación «HTML sin sanear» del 2026-11-28: en el EMR se pintaba como HTML, sin sanear, lo que escribe un usuario,
 * un paciente o un modelo de IA (notas del Médico Virtual, órdenes médicas, respuestas de IA). Un script en una nota
 * corría en el navegador del médico titular o del administrador.
 *
 * Regla: todo lo que llega al DOM como HTML pasa por `resources/js/Utils/htmlSeguro.js` (`markdownSeguro` para texto
 * con markdown, `htmlOrdenSeguro` para HTML enriquecido de órdenes) o está en la lista corta de excepciones de abajo,
 * cada una con su razón y con la evidencia de su saneado, que debe seguir en el archivo.
 *
 * Prueba pura (sin BD ni arranque de Laravel), del mismo estilo que PermissionsPolicyInventoryTest: recorre
 * `resources/js` y falla con archivo:línea. Corre en el despliegue; la de `node --test tests/js/htmlSeguro.test.mjs`
 * comprueba el saneado en sí.
 */
class HtmlSinSanearInventoryTest extends TestCase
{
    private const MODULO = '@/Utils/htmlSeguro';

    private const SANEADORES = ['markdownSeguro', 'htmlOrdenSeguro'];

    /**
     * Excepciones permanentes: archivo (relativo a resources/js) => [sumidero exacto, evidencia que debe seguir en el
     * archivo o null, razón].
     *
     * @var array<string, list<array{0: string, 1: string|null, 2: string}>>
     */
    private const EXCEPCIONES = [
        'Components/V2/AcompananteDrawer.vue' => [
            ['v-html="renderMarkdown(m.text)"', 'DOMPurify.sanitize(marked.parse(', 'Chat del Acompañante: DOMPurify sobre marked.'],
        ],
        'Components/V2/ResidenteDrawer.vue' => [
            ['v-html="renderMarkdown(m.text)"', 'DOMPurify.sanitize(marked.parse(', 'Chat del Residente: DOMPurify sobre marked (archivo reservado por otra ventana).'],
        ],
        'Components/V2/Dermatomes/DermatomesTab.vue' => [
            ['v-html="iaHtml"', 'DOMPurify.sanitize(marked.parse(', 'Resumen de IA de dermatomas: DOMPurify sobre marked.'],
        ],
        'Components/V2/Privacy/AvisoSimplificado.vue' => [
            ['v-html="html"', 'privacy-simplified.blade.php', 'Aviso de privacidad: texto fijo del repo renderizado por Blade con escape (SimplifiedNotice).'],
        ],
        'Pages/V2/Patients/Show.vue' => [
            ['document.write(', '<h2 style="margin-top:24px">Preparando visor DICOM...</h2>', 'Cargador del visor DICOM en la ventana nueva: cadena fija del repo, sin datos del paciente ni del usuario.'],
        ],
    ];

    /**
     * Archivos que corrige otro agente en su rama: se excluyen completos hasta que su arreglo llegue a main.
     * Vacía desde la integración del 28-nov (prog/interfaz-1): el expediente ya usa este módulo.
     *
     * @var array<string, string>
     */
    private const PENDIENTES = [];

    /** Únicos archivos que pueden montar el editor Quill con HTML (vue-quill lo carga con innerHTML). */
    private const EDITORES_QUILL = ['Components/Clinical/MedicalOrderManager.vue'];

    private static function raiz(): string
    {
        return dirname(__DIR__, 3).'/resources/js';
    }

    /** @return array<string, string> ruta relativa => contenido */
    private static function fuentes(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::raiz(), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (preg_match('/\.(vue|js|mjs|ts|jsx|tsx)$/', $file->getFilename())) {
                $out[substr($file->getPathname(), strlen(self::raiz()) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }
        ksort($out);

        return $out;
    }

    private static function linea(string $src, int $offset): int
    {
        return substr_count($src, "\n", 0, $offset) + 1;
    }

    /** Nombres de saneadores que el archivo importa del módulo seguro (con o sin alias). @return list<string> */
    private static function saneadoresImportados(string $src): array
    {
        $nombres = [];
        if (preg_match_all('/import\s*\{([^}]*)\}\s*from\s*[\'"]'.preg_quote(self::MODULO, '/').'(?:\.js)?[\'"]/', $src, $m)) {
            foreach ($m[1] as $lista) {
                foreach (explode(',', $lista) as $item) {
                    $partes = preg_split('/\s+as\s+/', trim($item));
                    if (in_array($partes[0], self::SANEADORES, true)) {
                        $nombres[] = trim(end($partes));
                    }
                }
            }
        }

        return $nombres;
    }

    /**
     * Revisa un archivo y devuelve las fallas («archivo:línea: motivo»). Pública y estática para probar el detector.
     *
     * @return list<string>
     */
    public static function revisar(string $rel, string $src): array
    {
        if (isset(self::PENDIENTES[$rel]) || $rel === 'Utils/htmlSeguro.js') {
            return [];
        }
        $fallas = [];
        $importados = self::saneadoresImportados($src);
        $llamadaSegura = $importados ? '(?:'.implode('|', array_map('preg_quote', $importados)).')\s*\(' : '(?!)';
        $excepciones = self::EXCEPCIONES[$rel] ?? [];
        $esExcepcion = function (string $sumidero) use ($excepciones, $src, $rel, &$fallas): bool {
            foreach ($excepciones as [$exacto, $evidencia]) {
                if (str_starts_with($sumidero, $exacto)) {
                    if ($evidencia !== null && ! str_contains($src, $evidencia)) {
                        $fallas[] = "{$rel}: la excepción «{$exacto}» ya no tiene su saneado («{$evidencia}»)";
                    }

                    return true;
                }
            }

            return false;
        };

        // v-html: la expresión empieza con un saneador importado del módulo.
        if (preg_match_all('/\bv-html\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $src, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $expr = ($hit[2][0] ?? '') !== '' ? $hit[2][0] : $hit[1][0];
                if (preg_match('/^\s*'.$llamadaSegura.'/', $expr) || $esExcepcion($hit[0][0])) {
                    continue;
                }
                $fallas[] = $rel.':'.self::linea($src, $hit[0][1])." v-html sin pasar por htmlSeguro: {$hit[0][0]}";
            }
        }

        // Sumideros de JS (y :innerHTML de plantilla): el valor es una llamada a un saneador del módulo.
        $sumideros = '/(?:(?<![\w$])(?:innerHTML|outerHTML)\s*(?:=(?!=)|:)|insertAdjacentHTML\s*\([^,]*,|document\s*\.\s*write(?:ln)?\s*\(|dangerouslyPasteHTML\s*\(|\.setHTML\s*\(|srcdoc\s*=|createContextualFragment\s*\()/';
        if (preg_match_all($sumideros, $src, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$texto, $pos]) {
                $resto = substr($src, $pos + strlen($texto), 200);
                if (preg_match('/^\s*([\'"`])\1\s*[;,)\n]/', $resto)) {
                    continue; // vaciar con cadena vacía no mete HTML
                }
                $resto = ltrim($resto, " \t\"'");
                $finLinea = strpos($src, "\n", $pos);
                $sumidero = substr($src, $pos, ($finLinea === false ? strlen($src) : $finLinea) - $pos);
                if (preg_match('/^'.$llamadaSegura.'/', $resto) || $esExcepcion(trim($sumidero))) {
                    continue;
                }
                $fallas[] = $rel.':'.self::linea($src, $pos).' HTML al DOM sin pasar por htmlSeguro: '.trim($sumidero);
            }
        }

        // Copias locales del markdown sin escape, o saneadores con el mismo nombre que no son los del módulo.
        if (preg_match_all('/\b(?:const|let|var|function)\s+(markdownToHtml|markdownSeguro|htmlOrdenSeguro)\b/', $src, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as [$nombre, $pos]) {
                $fallas[] = $rel.':'.self::linea($src, $pos)." definición local de {$nombre}: usa la de ".self::MODULO;
            }
        }

        // El editor Quill carga su contenido con innerHTML: solo donde se sanea antes.
        if (preg_match('/<QuillEditor\b/', $src, $q, PREG_OFFSET_CAPTURE)) {
            if (! in_array($rel, self::EDITORES_QUILL, true)) {
                $fallas[] = $rel.':'.self::linea($src, $q[0][1]).' editor Quill nuevo: sanea su contenido inicial con htmlOrdenSeguro y agrégalo a EDITORES_QUILL';
            } else {
                if (! preg_match('/=\s*ref\(\s*'.$llamadaSegura.'/', $src)) {
                    $fallas[] = "{$rel}: el contenido inicial del editor Quill no pasa por htmlOrdenSeguro";
                }
                if (preg_match_all('/\beditorContent\.value\s*=(?!=)\s*([^;\n]*)/', $src, $a, PREG_OFFSET_CAPTURE)) {
                    foreach ($a[1] as [$valor, $pos]) {
                        if (! preg_match('/^'.$llamadaSegura.'/', $valor)) {
                            $fallas[] = $rel.':'.self::linea($src, $pos)." el editor Quill recibe HTML sin sanear: {$valor}";
                        }
                    }
                }
            }
        }

        return $fallas;
    }

    public function test_todo_html_que_llega_al_dom_pasa_por_el_modulo_seguro(): void
    {
        $fallas = [];
        foreach (self::fuentes() as $rel => $src) {
            array_push($fallas, ...self::revisar($rel, $src));
        }

        $this->assertSame([], $fallas, "HTML sin sanear en resources/js:\n".implode("\n", $fallas));
    }

    public function test_el_modulo_seguro_existe_y_exporta_los_saneadores(): void
    {
        $src = (string) @file_get_contents(self::raiz().'/Utils/htmlSeguro.js');
        foreach (['escaparHtml', ...self::SANEADORES] as $f) {
            $this->assertMatchesRegularExpression('/export function '.$f.'\(/', $src, "htmlSeguro.js debe exportar {$f}");
        }
        $this->assertStringContainsString("from 'dompurify'", $src, 'el HTML enriquecido se sanea con DOMPurify (ya instalado)');
    }

    public function test_los_puntos_de_la_verificacion_quedan_cubiertos(): void
    {
        $f = self::fuentes();
        $this->assertStringContainsString('v-html="htmlOrdenSeguro(o.content)"', $f['Pages/V2/Consultations/Show.vue'], 'órdenes en la vista de la consulta');
        $this->assertStringContainsString('v-html="markdownSeguro(consultation.virtual_doctor_notes)"', $f['Pages/V2/Consultations/Show.vue'], 'notas del Médico Virtual');
        $this->assertStringContainsString('v-html="markdownSeguro(virtualDoctorAnswer)"', $f['Pages/V2/Consultations/Show.vue'], 'respuesta del Médico Virtual en la consulta');
        $this->assertStringContainsString('v-html="markdownSeguro(virtualDoctorAnswer)"', $f['Components/V2/ConsultationFormV2.vue'], 'respuesta del Médico Virtual en la captura');
        // Al editar, Consultations/Edit.vue pasa la orden guardada al formulario sin tocarla (así no se reescribe en
        // cada edición lo que el médico no cambió) y MedicalOrderManager la sanea antes de que el editor la meta al DOM.
        $this->assertMatchesRegularExpression('/editorContent\s*=\s*ref\(\s*htmlOrdenSeguro\(\s*props\.modelValue\.content/', $f['Components/Clinical/MedicalOrderManager.vue'], 'orden guardada al abrir el editor');
        $this->assertStringContainsString('dangerouslyPasteHTML(htmlOrdenSeguro(', $f['Components/Clinical/MedicalOrderManager.vue'], 'plantilla pegada en el editor');
        // Expediente (integración del 28-nov): órdenes en la lectura al lado y resumen de IA de resultados.
        $this->assertStringContainsString('v-html="htmlOrdenSeguro(o.content)"', $f['Components/V2/Expediente/LecturaEvento.vue'], 'órdenes en la lectura del expediente');
        $this->assertStringContainsString('v-html="markdownSeguro(aiSummaryContent)"', $f['Pages/V2/Patients/Partials/HistorialTab.vue'], 'resumen de IA desde la línea de tiempo');
        $this->assertStringContainsString('v-html="markdownSeguro(aiSummaryContent)"', $f['Pages/V2/Patients/Show.vue'], 'resumen de IA desde la pestaña Resultados');
    }

    public function test_las_excepciones_y_pendientes_apuntan_a_archivos_que_existen(): void
    {
        $f = self::fuentes();
        foreach ([...array_keys(self::EXCEPCIONES), ...array_keys(self::PENDIENTES), ...self::EDITORES_QUILL] as $rel) {
            $this->assertArrayHasKey($rel, $f, "{$rel} ya no existe: quítalo de la lista");
        }
    }

    public function test_el_detector_marca_lo_inseguro_y_acepta_lo_saneado(): void
    {
        $inseguros = [
            '<div v-html="nota"></div>',
            "<div v-html='x.y'></div>",
            '<div :innerHTML="nota"></div>',
            'el.innerHTML = respuesta;',
            "el.insertAdjacentHTML('beforeend', html)",
            'quill.clipboard.dangerouslyPasteHTML(plantilla.content)',
            'editor.setHTML(contenido)',
            'document.write(x)',
            'const markdownToHtml = (t) => t;',
            '<div v-html="markdownSeguro(x)"></div>', // sin importar del módulo
        ];
        foreach ($inseguros as $src) {
            $this->assertNotSame([], self::revisar('Prueba/Detector.vue', $src), "el detector no marcó: {$src}");
        }

        $seguro = "import { markdownSeguro, htmlOrdenSeguro as limpia } from '@/Utils/htmlSeguro';\n"
            ."<div v-html=\"markdownSeguro(nota)\"></div><p v-html='limpia(o.content)'></p>\n"
            ."el.innerHTML = limpia(x);\nel.innerHTML = '';\n";
        $this->assertSame([], self::revisar('Prueba/Detector.vue', $seguro), 'lo saneado y el vaciado con cadena vacía pasan');
    }
}
