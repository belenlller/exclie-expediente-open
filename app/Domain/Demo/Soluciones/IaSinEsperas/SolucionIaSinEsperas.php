<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\IaSinEsperas;

use App\Domain\Demo\Soluciones\SolucionDeMuestra;
use Illuminate\Validation\Rule;

/**
 * Pestaña «IA sin esperas», con dos demostraciones: contestar sin que nadie espere, y comparar requisitos con pruebas. La página no
 * llama a ninguna IA: enseña una corrida real grabada (`resources/demo-japon/ia-sin-esperas.json`, que escribe `export_tab.py` de la
 * pieza) y aquí solo se recalcula la regla de encaje con lo que elige el visitante. Personas, vacantes y ciudad son ficticias.
 */
final class SolucionIaSinEsperas implements SolucionDeMuestra
{
    public const VISTAS = ['espera', 'encaje'];

    public const CASOS_ESPERA = ['carrera', 'frecuente', 'dos', 'cambio', 'falta'];

    public const CASOS_ENCAJE = ['persona', 'vacante', 'tres', 'contradiccion', 'oculta'];

    public const PERSONAS = ['P1', 'P2', 'P3', 'P4', 'P5', 'P6'];

    public const VACANTES = ['V1', 'V2', 'V3', 'V4', 'V5', 'V6', 'V7', 'V8'];

    /** Las tres vacantes que piden lo mismo escrito distinto (el primer requisito de cada una). */
    private const MISMO_REQUISITO = ['V1', 'V2', 'V3'];

    public const ANIOS_MAXIMO = 15;

    public function __construct(private readonly ReglaDeEncaje $regla) {}

    public function vista(): string
    {
        return 'demo-japon.soluciones.ia-sin-esperas';
    }

    public function reglas(): array
    {
        return [
            'vista' => ['nullable', 'string', Rule::in(self::VISTAS)],
            'caso' => ['nullable', 'string', Rule::in([...self::CASOS_ESPERA, ...self::CASOS_ENCAJE])],
            'persona' => ['nullable', 'string', Rule::in(self::PERSONAS)],
            'vacante' => ['nullable', 'string', Rule::in(self::VACANTES)],
            'anios' => ['nullable', 'integer', 'between:0,'.self::ANIOS_MAXIMO],
        ];
    }

    public function datos(array $entrada, string $idioma): array
    {
        $grabado = self::grabacion();
        $vista = $entrada['vista'] ?? self::VISTAS[0];
        $casos = $vista === 'encaje' ? self::CASOS_ENCAJE : self::CASOS_ESPERA;
        $caso = in_array($entrada['caso'] ?? null, $casos, true) ? $entrada['caso'] : $casos[0];

        return ['vista' => $vista, 'caso' => $caso, 'casos' => $casos, 'modelo' => $grabado['model'], 'medido' => $grabado['measured'],
            ...($vista === 'encaje' ? $this->encaje($grabado['fit'], $caso, $entrada) : $this->espera($grabado['waiting'], $idioma))];
    }

    /** @return array<string, mixed> */
    public static function grabacion(): array
    {
        return json_decode((string) file_get_contents(resource_path('demo-japon/ia-sin-esperas.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    private function espera(array $g, string $idioma): array
    {
        $ja = $g['race']['ja']['arms'];

        return ['carrera' => $g['race'][$idioma], 'costos' => ['sin' => $ja['uncached_parts'], 'con' => $ja['prepared_parts']], 'frecuente' => $g['faq'][$idioma], 'dos' => $g['two'][$idioma], 'cambio' => $g['changed'][$idioma],
            'falta' => $g['missing'][$idioma], 'aciertos' => $g['score'], 'titulos' => array_map(fn (array $t): string => $t[$idioma], $g['titles'])];
    }

    private function encaje(array $g, string $caso, array $entrada): array
    {
        // Los casos con nombre propio traen su persona y su vacante; en los otros dos elige el visitante.
        [$persona, $vacante] = match ($caso) {
            'contradiccion' => ['P5', 'V7'],
            'oculta' => ['P6', 'V1'],
            'tres' => [$entrada['persona'] ?? 'P1', 'V1'],
            default => [$entrada['persona'] ?? 'P1', $entrada['vacante'] ?? 'V1'],
        };
        $anios = isset($entrada['anios']) ? (int) $entrada['anios'] : null;
        $comparar = fn (string $p, string $v): array => $this->regla->comparar($this->requisitos($g['jobs'][$v]['requirements'], $anios), $g['people'][$p]['evidence']);

        $renglones = match ($caso) {
            'vacante' => array_map(fn (string $p): array => ['persona' => $p, 'vacante' => $vacante], self::PERSONAS),
            'tres' => array_map(fn (string $v): array => ['persona' => $persona, 'vacante' => $v], self::MISMO_REQUISITO),
            'persona' => array_map(fn (string $v): array => ['persona' => $persona, 'vacante' => $v], self::VACANTES),
            default => [],
        };

        return ['persona' => $persona, 'vacante' => $vacante, 'anios' => $anios, 'personas' => $g['people'], 'vacantes' => $g['jobs'],
            'renglones' => array_map(fn (array $r): array => [...$r, ...$comparar($r['persona'], $r['vacante'])], $renglones),
            'detalle' => $comparar($persona, $vacante), 'oculta' => $g['hidden'], 'lecturas' => $g['readings'], 'totales' => $g['totals'], 'errores' => $g['wrong']];
    }

    /** Con `anios`, el visitante cambia cuántos años se piden donde la vacante pide años; lo demás queda igual. */
    private function requisitos(array $requisitos, ?int $anios): array
    {
        return $anios === null ? $requisitos : array_map(fn (array $r): array => $r['min_years'] === null ? $r : [...$r, 'min_years' => $anios], $requisitos);
    }
}
