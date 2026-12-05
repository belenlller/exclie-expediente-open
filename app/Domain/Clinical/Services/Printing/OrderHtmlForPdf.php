<?php

namespace App\Domain\Clinical\Services\Printing;

/**
 * HTML de una orden médica (consultation_orders.content: editor Quill u orden migrada de v1) listo para DomPDF.
 *
 * strip_tags con lista blanca no basta: conserva los atributos, y DomPDF incrusta archivos locales de su chroot (la
 * raíz del proyecto, que incluye storage/) si el HTML trae <img src> o un style con background-image:url()
 * (comprobado el 2026-11-28 con dompdf 3.1.6). Aquí quedan solo etiquetas de formato y, de los atributos, los de
 * alineación, celdas de tabla y un style con propiedades de texto sin funciones que carguen recursos.
 *
 * Verificación «HTML sin sanear» del 2026-11-28. Pruebas: tests/Unit/Clinical/OrderHtmlForPdfTest.php.
 */
final class OrderHtmlForPdf
{
    private const TAGS = [
        'p', 'br', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'sub', 'sup', 'small',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ol', 'ul', 'li', 'blockquote', 'pre', 'code', 'hr',
        'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
    ];

    private const CSS_PROPERTIES = [
        'color', 'background-color', 'text-align', 'text-decoration', 'font-weight', 'font-style', 'font-size', 'vertical-align',
    ];

    /** Funciones CSS permitidas en un valor (colores). Cualquier otra, como url(), descarta la declaración. */
    private const CSS_FUNCTIONS = ['rgb', 'rgba', 'hsl', 'hsla'];

    private const MAX_PASSES = 5;

    /**
     * @param  list<string>|null  $tags  Para conservar el formato que ya mostraba un impreso (p. ej. solo p y br). Solo
     *                                   restringe la lista base: una etiqueta que no esté en TAGS nunca se habilita.
     */
    public static function clean(?string $html, ?array $tags = null): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }
        $allowed = $tags === null ? self::TAGS : array_values(array_intersect(self::TAGS, array_map('strtolower', $tags)));

        // Un "<" que en HTML es texto (no va seguido de letra, "/", "!" o "?") se escapa antes: strip_tags lo tomaría
        // por etiqueta y se comería, p. ej., "<100 y >" de "Glucosa <100 y >50" (las órdenes migradas de v1 son
        // texto plano con las entidades ya decodificadas).
        $current = (string) preg_replace('/<(?![a-z\/!?])/i', '&lt;', $html);

        // Se repite hasta que quede estable: al quitar atributos, el texto que había dentro de un valor entre comillas
        // (p. ej. title="a><img src=…>") queda suelto y puede parecer una etiqueta; la siguiente pasada la quita.
        for ($i = 0; $i < self::MAX_PASSES; $i++) {
            $next = (string) preg_replace_callback(
                '/<([a-z][a-z0-9]*)\b([^>]*)>/i',
                fn (array $m) => '<'.$m[1].self::attributes($m[2]).'>',
                strip_tags($current, $allowed)
            );
            if ($next === $current) {
                return $current;
            }
            $current = $next;
        }

        // No se estabilizó (entrada patológica): solo texto, escapado.
        return htmlspecialchars(strip_tags($current), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Reconstruye los atributos permitidos, en su orden original y escapados. */
    private static function attributes(string $raw): string
    {
        $out = '';
        preg_match_all('/([a-z][a-z0-9-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $raw, $attrs, PREG_SET_ORDER);
        foreach ($attrs as $a) {
            $name = strtolower($a[1]);
            $value = html_entity_decode($a[2] !== '' ? $a[2] : (($a[3] ?? '') !== '' ? $a[3] : ($a[4] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $value = match ($name) {
                'style' => self::style($value),
                'colspan', 'rowspan', 'border' => preg_match('/^\d{1,3}$/', trim($value)) ? trim($value) : null,
                'align' => preg_match('/^(left|center|right|justify)$/i', trim($value)) ? strtolower(trim($value)) : null,
                'valign' => preg_match('/^(top|middle|bottom|baseline)$/i', trim($value)) ? strtolower(trim($value)) : null,
                default => null,
            };
            if ($value !== null && ! str_contains($out, ' '.$name.'=')) {
                $out .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8').'"';
            }
        }

        return $out;
    }

    private static function style(string $value): ?string
    {
        $kept = [];
        foreach (explode(';', $value) as $declaration) {
            $declaration = trim($declaration);
            $colon = strpos($declaration, ':');
            if ($colon === false || $colon === 0) {
                continue;
            }
            $property = strtolower(trim(substr($declaration, 0, $colon)));
            $val = trim(substr($declaration, $colon + 1));
            if (! in_array($property, self::CSS_PROPERTIES, true) || $val === '' || ! preg_match('/^[#a-z0-9.,%()\s-]+$/i', $val)) {
                continue;
            }
            preg_match_all('/([a-z-]+)\s*\(/i', $val, $functions);
            if (array_diff(array_map('strtolower', $functions[1]), self::CSS_FUNCTIONS) !== []) {
                continue;
            }
            $kept[] = $declaration;
        }

        return $kept === [] ? null : implode('; ', $kept);
    }
}
