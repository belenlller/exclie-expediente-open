<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Avisos;

use App\Domain\Demo\Soluciones\SolucionDeMuestra;

/**
 * Pestaña «solo suena cuando importa». Enseña una guardia SIMULADA ya corrida: los dos JSON de `resources/demo-japon/avisos` los
 * escribe la pieza `avisos` (Node.js) con `npm run demo` y `npm run latency`; aquí no hay monitores, mensajería ni IA. Las cuentas
 * de la página (qué sonaría sin filtro, por qué no se avisó) se hacen en PHP sobre esos eventos.
 */
final class SolucionAvisos implements SolucionDeMuestra
{
    /** El aviso que se abre solo: nadie contesta y sube a otra persona. */
    public const DE_EJEMPLO = 'A04';

    /** @var array<string, mixed>|null */
    private ?array $guardia = null;

    public function vista(): string
    {
        return 'demo-japon.soluciones.avisos';
    }

    public function reglas(): array
    {
        return [
            'sin_filtro' => ['nullable', 'in:1'],
            'aviso' => ['nullable', 'string', 'in:'.implode(',', array_column($this->guardia()['alerts'], 'id'))],
        ];
    }

    public function datos(array $entrada, string $idioma): array
    {
        $g = $this->guardia();
        $avisos = array_column($g['alerts'], null, 'id');
        $elegido = $avisos[$entrada['aviso'] ?? self::DE_EJEMPLO];

        $porque = array_count_values(array_column($g['crossings'], 'fate'));
        unset($porque['alert']);
        arsort($porque);

        return [
            'sin_filtro' => isset($entrada['sin_filtro']),
            'camas' => $g['beds'], 'minutos' => $g['minutes'], 'cambios' => $g['crossings'], 'avisos' => $avisos, 'seguidos' => $this->seguidos($g['alerts']),
            'elegido' => $elegido + ['pasos' => $this->pasos($elegido), 'texto' => $elegido['text'][$idioma] ?? $elegido['text']['en']],
            'recibidos' => $g['totals']['received'], 'sonarian' => count($g['crossings']), 'enviados' => count($avisos),
            'criticas' => $g['totals']['critical_readings'], 'criticas_sin_aviso' => $g['totals']['critical_without_alert'],
            'porque' => $porque, 'caidas' => $g['outages'], 'enlaces' => $g['links'], 'reglas' => $g['rules'],
            'latencia' => $this->leer('latency'),
        ];
    }

    /**
     * Cuántos avisos de la misma cama salieron justo antes (menos de 15 minutos entre uno y otro): sus marcas no caben en su minuto.
     *
     * @return array<string, int>
     */
    private function seguidos(array $avisos): array
    {
        $seguidos = $anterior = [];
        foreach ($avisos as $a) {
            $previo = $anterior[$a['bed']] ?? null;
            $seguidos[$a['id']] = $previo !== null && $a['min'] - $previo['min'] < 15 ? $seguidos[$previo['id']] + 1 : 0;
            $anterior[$a['bed']] = $a;
        }

        return $seguidos;
    }

    /** Minuto de la guardia (empieza a las 22:00) como hora de pared. */
    public static function hora(float $minuto): string
    {
        $m = 22 * 60 + (int) floor($minuto);

        return sprintf('%02d:%02d', intdiv($m, 60) % 24, $m % 60);
    }

    /**
     * Lo que pasó con un aviso, en orden y sin repetir: a quién se llamó en cada vuelta, si no salió el mensaje y quién acudió.
     *
     * @return list<array{min: float, tipo: string, a: list<string>}>
     */
    private function pasos(array $aviso): array
    {
        $pasos = [];
        foreach ($aviso['calls'] as $c) {
            if ($c['result'] === 'not_needed') {
                continue;
            }
            $clave = $c['result'].$c['step'];
            $pasos[$clave] ??= ['min' => $c['min'], 'tipo' => $c['result'] === 'sent' ? ($c['step'] > 0 ? 'sube' : 'enviado') : 'fallo', 'a' => []];
            $pasos[$clave]['a'] = array_values(array_unique([...$pasos[$clave]['a'], $c['to']]));
        }
        if ($aviso['ack'] !== null) {
            $pasos[] = ['min' => $aviso['ack']['min'], 'tipo' => 'acude', 'a' => [$aviso['ack']['by']]];
        }

        return array_values($pasos);
    }

    /** @return array<string, mixed> */
    private function guardia(): array
    {
        return $this->guardia ??= $this->leer('shift');
    }

    /** @return array<string, mixed> */
    private function leer(string $archivo): array
    {
        return json_decode((string) file_get_contents(resource_path("demo-japon/avisos/{$archivo}.json")), true, 32, JSON_THROW_ON_ERROR);
    }
}
