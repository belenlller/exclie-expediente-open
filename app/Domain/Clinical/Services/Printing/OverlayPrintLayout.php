<?php

namespace App\Domain\Clinical\Services\Printing;

use App\Models\PrescriptionTemplate;

/**
 * Arma las páginas de una plantilla "solo texto" para hoja pre-impresa (membretada o formato de
 * laboratorio). Todo en puntos (1/72 in) desde la esquina superior izquierda del papel.
 *
 * Garantía central: ningún renglón sale de la caja de su campo. Los campos simples se recortan
 * con "…"; los bloques de lista (recetas, estudios) continúan en hojas nuevas, repitiendo los
 * datos fijos (paciente, fecha…) en cada hoja.
 *
 * Config por campo en `layout_data` (llave = campo):
 *   x, y        esquina superior izquierda de la caja (pt)
 *   width       ancho de la caja (pt)
 *   height      alto de la caja (pt); por defecto, un renglón
 *   fontSize    pt (default 10) · bold · align left|center|right · lineHeight (default 1.2)
 *   rows        opcional: tops fijos de cada renglón (formatos con líneas impresas, p. ej. C10)
 *   text        para campos `static_*`: texto fijo
 *   uppercase   bool
 */
final class OverlayPrintLayout
{
    /** Campos de lista que paginan. */
    public const FLOW_FIELDS = ['prescriptions', 'studies_list'];

    /**
     * @param  array<string, string|list<list<array{0: string, 1: bool}>>>  $values
     *                                                                              string para campos simples; para listas, items → párrafos [texto, negrita]
     * @return list<list<array{x: float, y: float, width: float, height: float, fontSize: float, bold: bool, align: string, text: string}>>
     */
    public function pages(PrescriptionTemplate $template, array $values): array
    {
        $layout = $template->layout_data ?? [];
        $static = [];
        $flowChunks = [];

        foreach ($layout as $key => $cfg) {
            $cfg = $this->normalize($cfg);
            $value = str_starts_with($key, 'static_') ? ($cfg['text'] ?? '') : ($values[$key] ?? '');

            if (in_array($key, self::FLOW_FIELDS, true)) {
                $flowChunks[$key] = $this->paginateList($cfg, is_array($value) ? $value : $this->textToItems((string) $value));

                continue;
            }

            $text = is_array($value) ? $this->itemsToText($value) : (string) $value;
            $static = array_merge($static, $this->boxLines($cfg, $text));
        }

        $pageCount = max(1, ...array_values(array_map('count', $flowChunks ?: [[]])));
        $pages = [];
        for ($i = 0; $i < $pageCount; $i++) {
            $page = $static;
            foreach ($flowChunks as $chunks) {
                $page = array_merge($page, $chunks[$i] ?? []);
            }
            $pages[] = $page;
        }

        return $pages;
    }

    /** @return array<string, mixed> */
    private function normalize(array $cfg): array
    {
        $fontSize = (float) ($cfg['fontSize'] ?? 10);
        $lineHeight = (float) ($cfg['lineHeight'] ?? 1.2);

        return $cfg + [
            'fontSize' => $fontSize,
            'lineHeight' => $lineHeight,
            'bold' => ($cfg['fontWeight'] ?? null) === 'bold',
            'align' => 'left',
            'height' => $fontSize * $lineHeight,
            'uppercase' => false,
        ];
    }

    /** Renglones de un campo simple, recortados a su caja. */
    private function boxLines(array $cfg, string $text): array
    {
        if ($cfg['uppercase']) {
            $text = mb_strtoupper($text);
        }
        $lineH = $cfg['fontSize'] * $cfg['lineHeight'];
        $tops = $this->rowTops($cfg);
        $wrapped = HelveticaMetrics::wrap($text, (float) $cfg['width'], $cfg['fontSize'], (bool) $cfg['bold']);

        if (count($wrapped) > count($tops)) {
            $wrapped = array_slice($wrapped, 0, count($tops));
            $wrapped[count($tops) - 1] = $this->ellipsize(end($wrapped), $cfg);
        }

        $out = [];
        foreach ($wrapped as $i => $line) {
            $out[] = $this->line($cfg, $tops[$i], $line, (bool) $cfg['bold'], $lineH);
        }

        return $out;
    }

    /**
     * Reparte una lista en hojas. Un item no se parte entre hojas salvo que por sí solo no quepa.
     *
     * @param  list<list<array{0: string, 1: bool}>>  $items
     * @return list<list<array<string, mixed>>>
     */
    private function paginateList(array $cfg, array $items): array
    {
        $lineH = $cfg['fontSize'] * $cfg['lineHeight'];
        $tops = $this->rowTops($cfg);
        $capacity = count($tops);
        // Separación entre items: medio renglón si la caja es libre; en renglones fijos, ninguna.
        $gapRows = isset($cfg['rows']) ? 0 : 1;

        $pages = [];
        $page = [];
        $row = 0;
        foreach ($items as $item) {
            $lines = [];
            foreach ($item as [$text, $bold]) {
                $text = $cfg['uppercase'] ? mb_strtoupper($text) : $text;
                foreach (HelveticaMetrics::wrap($text, (float) $cfg['width'], $cfg['fontSize'], $bold || $cfg['bold']) as $l) {
                    $lines[] = [$l, $bold || $cfg['bold']];
                }
            }
            if ($lines === []) {
                continue;
            }
            $needed = count($lines);
            if ($row > 0 && $row + $needed > $capacity) {
                $pages[] = $page;
                $page = [];
                $row = 0;
            }
            foreach ($lines as [$text, $bold]) {
                if ($row >= $capacity) {
                    $pages[] = $page;
                    $page = [];
                    $row = 0;
                }
                $page[] = $this->line($cfg, $tops[$row], $text, $bold, $lineH);
                $row++;
            }
            $row += $gapRows;
        }
        if ($page !== []) {
            $pages[] = $page;
        }

        return $pages;
    }

    /** @return list<float> tops de cada renglón disponible en la caja */
    private function rowTops(array $cfg): array
    {
        if (! empty($cfg['rows'])) {
            return array_map('floatval', array_values($cfg['rows']));
        }
        $lineH = $cfg['fontSize'] * $cfg['lineHeight'];
        $count = max(1, (int) floor(((float) $cfg['height'] + 0.01) / $lineH));

        return array_map(fn ($i) => (float) $cfg['y'] + $i * $lineH, range(0, $count - 1));
    }

    private function line(array $cfg, float $top, string $text, bool $bold, float $lineH): array
    {
        return [
            'x' => (float) $cfg['x'],
            'y' => $top,
            'width' => (float) $cfg['width'],
            'height' => $lineH,
            'fontSize' => (float) $cfg['fontSize'],
            'bold' => $bold,
            'align' => (string) $cfg['align'],
            'text' => $text,
        ];
    }

    private function ellipsize(string $line, array $cfg): string
    {
        while ($line !== '' && HelveticaMetrics::textWidth($line.'…', $cfg['fontSize'], (bool) $cfg['bold']) > $cfg['width']) {
            $line = mb_substr($line, 0, -1);
        }

        return rtrim($line).'…';
    }

    /** @return list<list<array{0: string, 1: bool}>> */
    private function textToItems(string $text): array
    {
        return trim($text) === '' ? [] : [[[$text, false]]];
    }

    private function itemsToText(array $items): string
    {
        return implode('; ', array_map(fn ($item) => implode(' ', array_column($item, 0)), $items));
    }
}
