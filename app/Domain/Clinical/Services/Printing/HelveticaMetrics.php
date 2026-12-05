<?php

namespace App\Domain\Clinical\Services\Printing;

/**
 * Ancho real de texto en Helvetica (la fuente core que usa DomPDF), leído de los AFM que trae
 * el propio DomPDF. Sirve para partir renglones ANTES de renderizar: en hojas pre-impresas
 * el texto no puede desbordar su caja, así que no se puede dejar el ajuste de línea a DomPDF.
 */
final class HelveticaMetrics
{
    /** @var array<string, array<int, int>> ancho por código de carácter, en 1/1000 de em */
    private static array $widths = [];

    public static function textWidth(string $text, float $fontSize, bool $bold = false): float
    {
        $map = self::load($bold);
        $total = 0;
        foreach (mb_str_split(self::fold($text)) as $ch) {
            $total += $map[mb_ord($ch)] ?? $map[ord('n')];
        }

        return $total * $fontSize / 1000;
    }

    /**
     * Parte un texto en renglones que caben en $width puntos. Respeta saltos de línea; una
     * palabra más ancha que la caja se corta por caracteres.
     *
     * @return list<string>
     */
    public static function wrap(string $text, float $width, float $fontSize, bool $bold = false): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', trim($text)) as $paragraph) {
            $paragraph = preg_replace('/\s+/u', ' ', trim($paragraph));
            if ($paragraph === '') {
                continue;
            }
            $current = '';
            foreach (explode(' ', $paragraph) as $word) {
                $candidate = $current === '' ? $word : $current.' '.$word;
                if (self::textWidth($candidate, $fontSize, $bold) <= $width) {
                    $current = $candidate;

                    continue;
                }
                if ($current !== '') {
                    $lines[] = $current;
                }
                // Palabra sola más ancha que la caja: cortarla.
                while (self::textWidth($word, $fontSize, $bold) > $width) {
                    $cut = '';
                    foreach (mb_str_split($word) as $ch) {
                        if (self::textWidth($cut.$ch, $fontSize, $bold) > $width) {
                            break;
                        }
                        $cut .= $ch;
                    }
                    if ($cut === '') {
                        break;
                    }
                    $lines[] = $cut;
                    $word = mb_substr($word, mb_strlen($cut));
                }
                $current = $word;
            }
            if ($current !== '') {
                $lines[] = $current;
            }
        }

        return $lines;
    }

    /** Acentos y ñ miden como su letra base (diferencia < 1% en Helvetica). */
    private static function fold(string $text): string
    {
        return strtr($text, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            '¿' => '?', '¡' => '!', '°' => 'o', '·' => '.', '–' => '-', '—' => '-', '“' => '"', '”' => '"',
        ]);
    }

    /** @return array<int, int> */
    private static function load(bool $bold): array
    {
        $file = $bold ? 'Helvetica-Bold.afm' : 'Helvetica.afm';
        if (! isset(self::$widths[$file])) {
            $map = [];
            $path = base_path('vendor/dompdf/dompdf/lib/fonts/'.$file);
            foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
                if (preg_match('/^C (\d+) ; WX (\d+) ;/', $line, $m) && (int) $m[1] > 0) {
                    $map[(int) $m[1]] = (int) $m[2];
                }
            }
            self::$widths[$file] = $map;
        }

        return self::$widths[$file];
    }
}
