<?php

namespace App\Console\Commands\Exclie;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Clinical\Services\DermatomeFigureService;
use App\Domain\Clinical\Services\DermatomeOverlayGeometry;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Genera las figuras anatómicas de los mapas de dermatomas.
 *
 * Son 4 assets del PROYECTO (male/female × anterior/posterior), no algo por
 * paciente: se generan una vez, se comitean y prod solo las sirve. Por eso el
 * comando NO cobra créditos por defecto — cargarlos a la cartera de un médico
 * sería incorrecto. El consumo siempre queda en el log para poder auditarlo.
 *
 * Nada se publica a ojo: cada figura se mide contra la silueta de control con
 * IoU y solo se acepta si encaja. Si el modelo no respeta la estructura, el
 * módulo cae a la figura plana (--mode flat del generador) y sigue usable.
 */
class GenerateDermatomeFigures extends Command
{
    protected $signature = 'exclie:dermatomes:generate-figures
                            {--figure=* : male|female (por defecto ambas)}
                            {--view=* : anterior|posterior (por defecto ambas)}
                            {--min-iou=0.85 : encaje mínimo contra la silueta de control}
                            {--attempts=3 : intentos por figura}
                            {--bill-user= : ID del usuario a cobrar (por defecto NO cobra)}
                            {--dry-run : mide y reporta, no publica}
                            {--force : publica con IoU entre 0.80 y min-iou}';

    protected $description = 'Genera con Nano Banana las figuras anatómicas de dermatomas y valida su encaje';

    private const TARGET_W = 840;

    private const TARGET_H = 1960;

    public function handle(
        DermatomeFigureService $service,
        DermatomeOverlayGeometry $geometry,
        AiUsageTracker $tracker,
    ): int {
        if (! $service->isConfigured()) {
            $this->warn('Sin GOOGLE_API_KEY / GEMINI_API_KEY: no se genera nada.');
            $this->line('Las figuras existentes se conservan; si no hay, la UI usa la figura plana.');

            return self::SUCCESS;
        }

        $figuras = $this->option('figure') ?: ['male', 'female'];
        $vistas = $this->option('view') ?: ['anterior', 'posterior'];
        $minIou = (float) $this->option('min-iou');
        $intentos = (int) $this->option('attempts');
        $dryRun = (bool) $this->option('dry-run');

        $destino = public_path('anatomy/figures');
        $rechazadas = storage_path('app/anatomy-rejected');
        foreach ([$destino, $rechazadas] as $dir) {
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }

        $billingUser = $this->option('bill-user') ? User::find($this->option('bill-user')) : null;
        $resultados = [];
        $fallidas = [];

        foreach ($figuras as $figura) {
            foreach ($vistas as $vista) {
                $etiqueta = "{$figura}-{$vista}";
                $this->line("→ {$etiqueta}");

                $control = base_path("tools/dermatomes/control/{$etiqueta}.png");
                if (! is_file($control)) {
                    $this->error("  falta la silueta de control. Corre: python3 tools/dermatomes/build_dermatome_svg.py --mode silhouette");
                    $fallidas[] = $etiqueta;

                    continue;
                }

                $silueta = file_get_contents($control);
                $ctl = $geometry->analizarPng($silueta, cuerpoEsClaro: true);

                $mejor = null;

                for ($i = 1; $i <= $intentos; $i++) {
                    $b64 = $service->renderFromSilhouette($silueta, $figura, $vista, attempts: 1);
                    if ($b64 === null) {
                        continue;
                    }

                    $this->cobrarSiAplica($service, $tracker, $billingUser, $etiqueta);

                    $png = base64_decode($b64, true);
                    if ($png === false) {
                        continue;
                    }

                    // El modelo devuelve su propio encuadre: se reencuadra para
                    // que su bbox coincida con la de la silueta antes de medir.
                    $gen = $geometry->analizarPng($png, cuerpoEsClaro: false);

                    if ($gen['bbox'] === null || $ctl['bbox'] === null) {
                        continue;
                    }

                    $alineada = $geometry->alinearABbox(
                        $png,
                        $gen['bbox'],
                        $this->escalarBbox($ctl['bbox'], $ctl['w'], $ctl['h']),
                        self::TARGET_W,
                        self::TARGET_H,
                    );
                    if ($alineada === null) {
                        continue;
                    }

                    $iou = $this->medirEncaje($geometry, $alineada, $silueta);
                    $this->line(sprintf('  intento %d/%d · IoU %.3f', $i, $intentos, $iou));

                    if ($mejor === null || $iou > $mejor['iou']) {
                        $mejor = ['iou' => $iou, 'png' => $alineada, 'intento' => $i];
                    }

                    if ($iou >= $minIou) {
                        break;
                    }
                }

                if ($mejor === null) {
                    $this->error('  sin imagen utilizable tras los reintentos.');
                    $fallidas[] = $etiqueta;

                    continue;
                }

                $aceptable = $mejor['iou'] >= $minIou
                    || ($this->option('force') && $mejor['iou'] >= 0.80);

                if (! $aceptable) {
                    file_put_contents("{$rechazadas}/{$etiqueta}.png", $mejor['png']);
                    $this->warn(sprintf('  RECHAZADA (IoU %.3f < %.2f). Guardada en storage/app/anatomy-rejected/ para inspección.', $mejor['iou'], $minIou));
                    $fallidas[] = $etiqueta;

                    continue;
                }

                if ($dryRun) {
                    $this->info(sprintf('  aceptable (IoU %.3f) — dry-run, no se publica.', $mejor['iou']));
                } else {
                    file_put_contents("{$destino}/{$etiqueta}.webp", $mejor['png']);
                    $this->info(sprintf('  publicada (IoU %.3f, intento %d).', $mejor['iou'], $mejor['intento']));
                }

                $resultados[$etiqueta] = [
                    'iou' => $mejor['iou'],
                    'intento' => $mejor['intento'],
                    'bytes' => strlen($mejor['png']),
                ];
            }
        }

        if ($fallidas !== []) {
            $this->error('Vistas sin publicar: '.implode(', ', $fallidas));
            $this->line('No se reescribe el MANIFEST: nunca se publica un juego a medias.');

            return self::FAILURE;
        }

        if (! $dryRun) {
            $this->escribirManifest($service, $resultados);
            $this->info('MANIFEST.json actualizado.');
        }

        return self::SUCCESS;
    }

    /**
     * La bbox de la silueta viene en coordenadas del control (420×980);
     * el lienzo destino es 2×, así que se escala.
     */
    private function escalarBbox(array $bbox, int $w, int $h): array
    {
        $fx = self::TARGET_W / $w;
        $fy = self::TARGET_H / $h;

        return [
            (int) round($bbox[0] * $fx), (int) round($bbox[1] * $fy),
            (int) round($bbox[2] * $fx), (int) round($bbox[3] * $fy),
        ];
    }

    /**
     * Mide el encaje comparando ambas máscaras al MISMO tamaño (el del control).
     */
    /**
     * Ambas máscaras se muestrean sobre la MISMA rejilla interna, así que se
     * comparan directamente sin reescalados intermedios que introduzcan error.
     */
    private function medirEncaje(DermatomeOverlayGeometry $geometry, string $generadaPng, string $controlPng): float
    {
        [$maskGen] = $geometry->mascaraDesdePng($generadaPng, cuerpoEsClaro: false);
        [$maskControl] = $geometry->mascaraDesdePng($controlPng, cuerpoEsClaro: true);

        return $geometry->iou($maskGen, $maskControl);
    }

    private function cobrarSiAplica(
        DermatomeFigureService $service,
        AiUsageTracker $tracker,
        ?User $billingUser,
        string $etiqueta,
    ): void {
        $uso = $service->getLastUsage();

        // El costo SIEMPRE queda registrado, se cobre o no.
        Log::info('Dermatomas: figura generada con Nano Banana', [
            'figura' => $etiqueta, 'modelo' => $service->getModel(), 'uso' => $uso,
            'cobrado_a' => $billingUser?->id,
        ]);

        if (! $billingUser) {
            return;
        }

        try {
            if ($uso && ($uso['totalTokenCount'] ?? 0) > 0) {
                $tracker->trackGeminiUsage(
                    user: $billingUser,
                    usageData: [
                        'promptTokenCount' => $uso['promptTokenCount'],
                        'candidatesTokenCount' => $uso['candidatesTokenCount'] + $uso['thoughtsTokenCount'],
                    ],
                    feature: AiFeature::IMAGEN_GENERACION,
                    modelString: $service->getModel(),
                    context: "dermatomas:figura:{$etiqueta}",
                );
            } else {
                $tracker->trackFixedUsage(
                    user: $billingUser,
                    feature: AiFeature::IMAGEN_GENERACION,
                    modelSlug: $service->getModel(),
                    units: 1,
                    context: "dermatomas:figura:{$etiqueta}",
                );
            }
        } catch (\Throwable $e) {
            // Nunca bloquear la generación por un fallo de tracking.
            Log::warning('Dermatomas: no se pudo registrar el consumo', ['error' => $e->getMessage()]);
        }
    }

    /**
     * La versión es el sha1 de los propios assets: es imposible olvidar subirla
     * cuando cambia una figura, que es justo el error que la constante manual
     * SVG_VERSION permitía cometer.
     */
    private function escribirManifest(DermatomeFigureService $service, array $resultados): void
    {
        $dir = public_path('anatomy');
        $huellas = [];

        foreach (glob("{$dir}/figures/*.webp") as $f) {
            $huellas[] = basename($f).':'.sha1_file($f);
        }
        foreach (glob("{$dir}/regions/*.json") as $f) {
            $huellas[] = basename($f).':'.sha1_file($f);
        }
        sort($huellas);

        file_put_contents("{$dir}/MANIFEST.json", json_encode([
            'version' => substr(sha1(implode('|', $huellas)), 0, 12),
            'generated_at' => now()->toIso8601String(),
            'model' => $service->getModel(),
            'figures' => $resultados,
            'attribution' => 'Figuras generadas por IA (Gemini 3 Pro Image) a partir de la silueta '
                .'paramétrica propia de tools/dermatomes/build_dermatome_svg.py. '
                .'No son fotografías de pacientes.',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
