<?php

namespace App\Domain\Clinical\Services;

use RuntimeException;

/**
 * Geometría compartida de los mapas de dermatomas.
 *
 * Lee los polígonos que produce `tools/dermatomes/build_dermatome_svg.py` y los
 * traduce a píxeles del lienzo destino. Lo usan dos consumidores:
 *  - el comando que genera las figuras (para medir el encaje con IoU),
 *  - el renderizador del snapshot firmado (para pintar las zonas marcadas).
 *
 * Como los paths son polilíneas puras (M/L/Z), aquí basta con parsear números:
 * no hace falta un rasterizador de SVG, que es justo lo que permite hacer el
 * snapshot en el servidor con GD (Imagick no está instalado).
 */
class DermatomeOverlayGeometry
{
    /** @var array<string, array> */
    private array $cache = [];

    /**
     * @return array{viewBox:array, figure:string, view:string, colors:array, regions:array}
     */
    public function load(string $figure, string $view): array
    {
        $clave = "{$figure}-{$view}";

        if (! isset($this->cache[$clave])) {
            $path = public_path("anatomy/regions/{$clave}.json");
            if (! is_file($path)) {
                throw new RuntimeException("Falta la geometría {$clave}.json (regenera con build_dermatome_svg.py).");
            }
            $this->cache[$clave] = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        }

        return $this->cache[$clave];
    }

    /**
     * Regiones de una vista indexadas por código, agrupando la lateralidad.
     *
     * @return array<string, list<array>>
     */
    public function porCodigo(string $figure, string $view): array
    {
        $out = [];
        foreach ($this->load($figure, $view)['regions'] as $r) {
            $out[$r['code']][] = $r;
        }

        return $out;
    }

    /**
     * Convierte el path de una región a una lista plana de coordenadas en
     * píxeles del lienzo destino, en el formato que espera imagefilledpolygon.
     *
     * @return list<int>  [x1,y1,x2,y2,…]
     */
    public function polygonFor(array $region, int $targetW, int $targetH, array $viewBox): array
    {
        [, , $vbW, $vbH] = $viewBox;
        $escalaX = $targetW / $vbW;
        $escalaY = $targetH / $vbH;

        preg_match_all('/(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $region['d'], $m, PREG_SET_ORDER);

        $puntos = [];
        foreach ($m as $par) {
            $puntos[] = (int) round(((float) $par[1]) * $escalaX);
            $puntos[] = (int) round(((float) $par[2]) * $escalaY);
        }

        return $puntos;
    }

    /**
     * Máscara binaria del cuerpo a partir de un PNG: true donde hay figura.
     * Umbral por luminancia; sirve tanto para la silueta de control (blanco
     * sobre negro) como para lo que devuelve el modelo (cuerpo sobre fondo
     * claro), invirtiendo el criterio.
     *
     * @return array{0:list<bool>, 1:int, 2:int}
     */
    /**
     * Rejilla de medición. Se muestrea a esta resolución en lugar de recorrer el
     * PNG completo: 840×1960 son 1.6 M de píxeles y un array PHP de booleanos de
     * ese tamaño agota la memoria. Para medir solapamiento, esta rejilla sobra.
     */
    private const REJILLA_W = 210;

    private const REJILLA_H = 490;

    public function mascaraDesdePng(string $pngBinario, bool $cuerpoEsClaro = true, int $umbral = 128): array
    {
        $img = @imagecreatefromstring($pngBinario);
        if ($img === false) {
            throw new RuntimeException('No se pudo decodificar el PNG.');
        }

        $anchoReal = imagesx($img);
        $altoReal = imagesy($img);
        $w = self::REJILLA_W;
        $h = self::REJILLA_H;
        $pasoX = $anchoReal / $w;
        $pasoY = $altoReal / $h;

        // Silueta de control: blanco puro sobre negro, el umbral fijo basta.
        // Figura generada: el fondo lo elige el modelo (nos dio gris 229 con piel
        // en 205), así que fijar un número a mano era frágil — con 235 el fondo
        // caía dentro de la máscara y el IoU salía mal aunque la figura fuera
        // correcta. Se deduce el fondo de las esquinas y se marca como cuerpo
        // todo lo que se aparte de él.
        $tolerancia = null;
        if (! $cuerpoEsClaro) {
            $esquinas = [];
            foreach ([[2, 2], [$anchoReal - 3, 2], [2, $altoReal - 3], [$anchoReal - 3, $altoReal - 3]] as [$ex, $ey]) {
                $esquinas[] = $this->luminancia(imagecolorat($img, $ex, $ey));
            }
            sort($esquinas);
            $fondo = ($esquinas[1] + $esquinas[2]) / 2;   // mediana, ignora esquinas raras
            $tolerancia = 16.0;
        }

        $mask = [];
        for ($y = 0; $y < $h; $y++) {
            $srcY = (int) min($altoReal - 1, $y * $pasoY);
            for ($x = 0; $x < $w; $x++) {
                $srcX = (int) min($anchoReal - 1, $x * $pasoX);
                $lum = $this->luminancia(imagecolorat($img, $srcX, $srcY));
                $mask[] = $cuerpoEsClaro
                    ? $lum >= $umbral
                    : abs($lum - $fondo) > $tolerancia;
            }
        }

        imagedestroy($img);

        return [$mask, $w, $h, $anchoReal, $altoReal];
    }

    /**
     * Analiza un PNG y devuelve la máscara junto con su caja envolvente YA
     * convertida a píxeles del propio PNG.
     *
     * La conversión importa: la máscara se mide sobre una rejilla reducida, así
     * que usar esa caja como coordenadas de recorte sobre la imagen completa
     * recortaba una esquina y la ampliaba.
     *
     * @return array{mask:list<bool>, gw:int, gh:int, w:int, h:int, bbox:?array}
     */
    public function analizarPng(string $pngBinario, bool $cuerpoEsClaro): array
    {
        [$mask, $gw, $gh, $w, $h] = $this->mascaraDesdePng($pngBinario, $cuerpoEsClaro);
        $caja = $this->bbox($mask, $gw, $gh);

        if ($caja !== null) {
            $fx = $w / $gw;
            $fy = $h / $gh;
            $caja = [
                (int) round($caja[0] * $fx), (int) round($caja[1] * $fy),
                (int) round($caja[2] * $fx), (int) round($caja[3] * $fy),
            ];
        }

        return ['mask' => $mask, 'gw' => $gw, 'gh' => $gh, 'w' => $w, 'h' => $h, 'bbox' => $caja];
    }

    private function luminancia(int $color): float
    {
        return (($color >> 16 & 0xFF) * 299 + ($color >> 8 & 0xFF) * 587 + ($color & 0xFF) * 114) / 1000;
    }

    /**
     * Intersección sobre unión entre dos máscaras del mismo tamaño.
     * Es el criterio numérico que decide si la figura generada encaja con la
     * silueta de control — en lugar de mirarla y opinar.
     */
    public function iou(array $a, array $b): float
    {
        $n = min(count($a), count($b));
        $inter = 0;
        $union = 0;

        for ($i = 0; $i < $n; $i++) {
            $x = $a[$i];
            $y = $b[$i];
            if ($x && $y) {
                $inter++;
            }
            if ($x || $y) {
                $union++;
            }
        }

        return $union === 0 ? 0.0 : round($inter / $union, 4);
    }

    /**
     * Caja envolvente de una máscara: [minX, minY, maxX, maxY] o null si vacía.
     */
    public function bbox(array $mask, int $w, int $h): ?array
    {
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y++) {
            $fila = $y * $w;
            for ($x = 0; $x < $w; $x++) {
                if ($mask[$fila + $x]) {
                    if ($x < $minX) {
                        $minX = $x;
                    }
                    if ($x > $maxX) {
                        $maxX = $x;
                    }
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    if ($y > $maxY) {
                        $maxY = $y;
                    }
                }
            }
        }

        return $maxX < 0 ? null : [$minX, $minY, $maxX, $maxY];
    }

    /**
     * Reencuadra la imagen generada para que su caja envolvente coincida con la
     * de la silueta de control, y la devuelve al tamaño destino. Esto absorbe
     * el reencuadre/zoom que el modelo introduce aunque se le pida no hacerlo.
     */
    public function alinearABbox(string $pngBinario, array $bboxOrigen, array $bboxDestino, int $targetW, int $targetH): ?string
    {
        $src = @imagecreatefromstring($pngBinario);
        if ($src === false) {
            return null;
        }

        [$oX0, $oY0, $oX1, $oY1] = $bboxOrigen;
        [$dX0, $dY0, $dX1, $dY1] = $bboxDestino;

        $anchoOrigen = max(1, $oX1 - $oX0);
        $altoOrigen = max(1, $oY1 - $oY0);
        $anchoDestino = max(1, $dX1 - $dX0);
        $altoDestino = max(1, $dY1 - $dY0);

        $escala = min($anchoDestino / $anchoOrigen, $altoDestino / $altoOrigen);

        // El relleno del margen copia el fondo REAL de la imagen generada. Con un
        // gris fijo se creaba un segundo color de fondo y la detección por
        // esquinas leía el nuestro, marcando el fondo del modelo como cuerpo.
        $esq = imagecolorat($src, 2, 2);
        $dst = imagecreatetruecolor($targetW, $targetH);
        imagefill($dst, 0, 0, imagecolorallocate($dst,
            $esq >> 16 & 0xFF, $esq >> 8 & 0xFF, $esq & 0xFF));

        $wDest = (int) round($anchoOrigen * $escala);
        $hDest = (int) round($altoOrigen * $escala);
        $offsetX = (int) round($dX0 + ($anchoDestino - $wDest) / 2);
        $offsetY = (int) round($dY0 + ($altoDestino - $hDest) / 2);

        imagecopyresampled($dst, $src, $offsetX, $offsetY, $oX0, $oY0, $wDest, $hDest, $anchoOrigen, $altoOrigen);
        imagedestroy($src);

        // WebP: la misma ilustración pesa ~38 KB contra ~600 KB en PNG, y el tab
        // llega a cargar hasta dos figuras a la vez.
        ob_start();
        imagewebp($dst, null, 88);
        $salida = ob_get_clean();
        imagedestroy($dst);

        return $salida;
    }
}
