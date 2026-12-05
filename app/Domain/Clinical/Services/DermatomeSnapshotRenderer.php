<?php

namespace App\Domain\Clinical\Services;

use App\Models\DermatomeAssessment;
use Illuminate\Support\Facades\Log;

/**
 * Compone el PNG inmutable de una evaluación firmada.
 *
 * Se hace EN EL SERVIDOR, no en el navegador: el registro de NOM-004 tiene que
 * poder reproducirse y auditarse dentro de diez años, y eso no puede depender
 * de qué navegador tenía abierto el médico ese día.
 *
 * Es viable con GD (Imagick no está instalado) porque nuestra geometría son
 * polilíneas puras: `imagefilledpolygon` basta, sin rasterizador de SVG.
 */
class DermatomeSnapshotRenderer
{
    private const ANCHO_VISTA = 840;

    private const ALTO_VISTA = 1960;

    private const SEPARACION = 40;

    private const ALTO_PIE = 300;

    public function __construct(private DermatomeOverlayGeometry $geometry) {}

    /**
     * @return array{png:string, width:int, height:int}|null
     */
    public function render(DermatomeAssessment $assessment): ?array
    {
        $assessment->loadMissing(['marks.dermatome', 'doctor', 'signedBy']);

        $figura = $assessment->figure ?: 'male';
        $vistas = ['anterior', 'posterior'];

        $lienzos = [];
        foreach ($vistas as $vista) {
            $img = $this->renderVista($assessment, $figura, $vista);
            if ($img !== null) {
                $lienzos[] = $img;
            }
        }

        if ($lienzos === []) {
            Log::warning('Dermatomas: sin figuras para el snapshot', [
                'assessment_id' => $assessment->id, 'figura' => $figura,
            ]);

            return null;
        }

        $ancho = count($lienzos) * self::ANCHO_VISTA + (count($lienzos) - 1) * self::SEPARACION;
        $alto = self::ALTO_VISTA + self::ALTO_PIE;

        $final = imagecreatetruecolor($ancho, $alto);
        imagefill($final, 0, 0, imagecolorallocate($final, 255, 255, 255));

        $x = 0;
        foreach ($lienzos as $img) {
            imagecopy($final, $img, $x, 0, 0, 0, self::ANCHO_VISTA, self::ALTO_VISTA);
            imagedestroy($img);
            $x += self::ANCHO_VISTA + self::SEPARACION;
        }

        $this->dibujarPie($final, $assessment, $ancho, self::ALTO_VISTA);

        ob_start();
        imagepng($final, null, 6);
        $png = ob_get_clean();
        imagedestroy($final);

        return ['png' => $png, 'width' => $ancho, 'height' => $alto];
    }

    private function renderVista(DermatomeAssessment $assessment, string $figura, string $vista): ?\GdImage
    {
        $ruta = public_path("anatomy/figures/{$figura}-{$vista}.webp");
        $img = is_file($ruta) ? @imagecreatefromwebp($ruta) : null;

        if (! $img) {
            return null;
        }

        $lienzo = imagecreatetruecolor(self::ANCHO_VISTA, self::ALTO_VISTA);
        imagecopyresampled(
            $lienzo, $img, 0, 0, 0, 0,
            self::ANCHO_VISTA, self::ALTO_VISTA, imagesx($img), imagesy($img)
        );
        imagedestroy($img);

        imagealphablending($lienzo, true);

        $geo = $this->geometry->load($figura, $vista);
        $porCodigo = [];
        foreach ($assessment->marks as $m) {
            $code = $m->dermatome?->code;
            if ($code) {
                $porCodigo[$code] = $m;
            }
        }

        foreach ($geo['regions'] as $region) {
            $marca = $porCodigo[$region['code']] ?? null;
            if (! $marca || ! $this->marcaCubre($marca, $region['bodySide'], $vista)) {
                continue;
            }

            $puntos = $this->geometry->polygonFor($region, self::ANCHO_VISTA, self::ALTO_VISTA, $geo['viewBox']);
            if (count($puntos) < 6) {
                continue;
            }

            [$r, $g, $b] = $this->hexARgb($marca->color ?: '#f44336');
            $relleno = imagecolorallocatealpha($lienzo, $r, $g, $b, 58); // ~55% opaco
            imagefilledpolygon($lienzo, $puntos, $relleno);

            $borde = imagecolorallocatealpha($lienzo, $r, $g, $b, 20);
            imagesetthickness($lienzo, 3);
            imagepolygon($lienzo, $puntos, $borde);
        }

        // Códigos sobre el centroide de la zona marcada más grande.
        $etiquetas = [];
        foreach ($geo['regions'] as $region) {
            $marca = $porCodigo[$region['code']] ?? null;
            if (! $marca || ! $this->marcaCubre($marca, $region['bodySide'], $vista)) {
                continue;
            }
            $previa = $etiquetas[$region['code']] ?? null;
            if (! $previa || $region['area'] > $previa['area']) {
                $etiquetas[$region['code']] = $region;
            }
        }

        $negro = imagecolorallocate($lienzo, 25, 30, 38);
        $blanco = imagecolorallocate($lienzo, 255, 255, 255);
        $escalaX = self::ANCHO_VISTA / $geo['viewBox'][2];
        $escalaY = self::ALTO_VISTA / $geo['viewBox'][3];

        foreach ($etiquetas as $code => $region) {
            $cx = (int) round($region['centroid'][0] * $escalaX) - 12;
            $cy = (int) round($region['centroid'][1] * $escalaY) - 8;
            // Halo blanco para que el código se lea sobre cualquier relleno.
            foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$dx, $dy]) {
                imagestring($lienzo, 5, $cx + $dx, $cy + $dy, $code, $blanco);
            }
            imagestring($lienzo, 5, $cx, $cy, $code, $negro);
        }

        return $lienzo;
    }

    /**
     * ¿La marca aplica a esta mitad del cuerpo? El `side` puede ser bilateral o
     * lateralizado (`left_anterior`…).
     */
    private function marcaCubre(object $marca, string $bodySide, string $vista): bool
    {
        $side = $marca->side ?: 'both';

        // 'both' y los puramente laterales aplican a las dos caras.
        if ($side === 'both') {
            return true;
        }
        if ($side === 'left' || $side === 'right') {
            return $bodySide === 'center' || $bodySide === $side;
        }

        // A partir de aquí el lado nombra una cara: debe coincidir con la vista.
        [$lateral, $cara] = str_contains($side, '_')
            ? explode('_', $side, 2)
            : [null, $side];

        if ($cara !== $vista) {
            return false;
        }

        return $lateral === null || $bodySide === 'center' || $bodySide === $lateral;
    }

    private function dibujarPie(\GdImage $img, DermatomeAssessment $assessment, int $ancho, int $y): void
    {
        $gris = imagecolorallocate($img, 120, 128, 138);
        $negro = imagecolorallocate($img, 25, 30, 38);
        $linea = imagecolorallocate($img, 205, 210, 216);

        imageline($img, 24, $y + 8, $ancho - 24, $y + 8, $linea);

        $cursor = $y + 26;
        imagestring($img, 5, 24, $cursor, 'DERMATOMAS - '.mb_strtoupper($assessment->event_label ?? ''), $negro);
        $cursor += 26;

        foreach ($assessment->marks as $m) {
            if ($cursor > $y + self::ALTO_PIE - 60) {
                imagestring($img, 3, 24, $cursor, '...', $gris);
                break;
            }

            [$r, $g, $b] = $this->hexARgb($m->color ?: '#f44336');
            imagefilledrectangle($img, 24, $cursor + 2, 36, $cursor + 14, imagecolorallocate($img, $r, $g, $b));

            $texto = sprintf(
                '%s  %s/10  %s%s',
                $m->dermatome?->code ?? '?',
                $m->pain_level ?? '-',
                $m->pain_type ?? '',
                $m->notes ? '  - '.mb_substr($m->notes, 0, 60) : ''
            );
            imagestring($img, 3, 46, $cursor, $texto, $negro);
            $cursor += 20;
        }

        if ($assessment->notes) {
            $cursor += 6;
            imagestring($img, 3, 24, $cursor, 'Nota: '.mb_substr($assessment->notes, 0, 150), $negro);
            $cursor += 20;
        }

        $firma = sprintf(
            'Firmada por %s  -  %s',
            $assessment->signedBy?->name ?? $assessment->doctor?->name ?? '',
            optional($assessment->signed_at)->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i')
        );
        imagestring($img, 3, 24, $y + self::ALTO_PIE - 30, $firma, $gris);
    }

    /** @return array{0:int,1:int,2:int} */
    private function hexARgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}
