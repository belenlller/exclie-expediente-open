<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Domain\Clinical\Services\DashboardIndicatorsService;
use App\Domain\Clinical\Services\DashboardPeriodResolver;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Cifras del tablero de inicio para el Residente (Regla 12, integración del 28-nov-2026): las mismas que ve el usuario
 * en `/v2/dashboard`, del mismo servicio y con su alcance de omisión. No acepta otro alcance: el selector de médico o
 * de establecimiento es solo de la pantalla de administración. Son conteos agregados, sin datos de pacientes.
 */
class DashboardIndicatorsTool implements Tool
{
    private const SCOPE_LABELS = [
        'propio' => 'sus consultas',
        'equipo' => 'las consultas de sus médicos del equipo',
        'establecimiento' => 'todo el establecimiento',
    ];

    public function __construct(private readonly User $user) {}

    public function description(): string
    {
        return 'Consulta las cifras del tablero de inicio del usuario: consultas del periodo, de primera vez y '
            .'subsecuentes, la comparación con el periodo anterior y cuántos pacientes nuevos del periodo anterior ya '
            .'regresaron. Usa el mismo alcance que su tablero (un médico, sus consultas; administración sin perfil de '
            .'médico, el establecimiento; un asistente, las de sus médicos). Úsala para preguntas como «¿cuántas '
            .'consultas llevo este mes?» o «¿cuántos pacientes nuevos tuve?».';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'periodo' => $schema->string()
                ->enum(DashboardPeriodResolver::PERIODS)
                ->description('7d, 15d, mes (este mes), 3m, 6m o 12m. Sin periodo, o si aún no se abre por falta de historia, el que sugiere el tablero'),
        ];
    }

    public function handle(Request $request): string
    {
        $requested = $request['periodo'] ?? null;
        $data = app(DashboardIndicatorsService::class)->forUser(
            $this->user,
            orgNow()->toImmutable(),
            is_string($requested) ? $requested : null,
        );

        if ($data['scope'] === 'ninguno') {
            return json_encode([
                'alcance' => 'sin indicadores',
                'nota' => 'Este usuario no tiene consulta propia ni equipo: su tablero muestra la agenda del día y lo pendiente, sin cifras de consultas.',
            ], JSON_UNESCAPED_UNICODE);
        }

        $labels = array_column($data['period']['options'], 'label', 'id');
        $out = [
            'alcance' => self::SCOPE_LABELS[$data['scope']] ?? $data['scope'],
            'periodo' => $labels[$data['period']['selected']] ?? $data['period']['selected'],
            'periodos_abiertos' => array_values(array_map(
                fn (array $o) => $o['label'],
                array_filter($data['period']['options'], fn (array $o) => $o['enabled']),
            )),
            'historia_desde' => $data['history']['first_consulted_on'] ?? null,
        ];

        $f = $data['figures'];
        if ($f === null) {
            $out['nota'] = 'Todavía no hay consultas registradas en este alcance.';

            return json_encode($out, JSON_UNESCAPED_UNICODE);
        }

        $out += [
            'rango' => [$f['range']['from'], $f['range']['to']],
            'consultas' => $f['totals']['consultations'],
            'primera_vez' => $f['totals']['first_time'],
            'subsecuentes' => $f['totals']['follow_up'],
            'comparacion' => $f['comparison']['available']
                ? [
                    'periodo_anterior' => $f['comparison']['range_label'],
                    'consultas' => $f['comparison']['previous_total'],
                    'cambio_pct' => $f['comparison']['delta_pct'],
                ]
                : 'Sin comparación: hace falta historia de '.$f['comparison']['needs'].'.',
            'regreso_de_nuevos' => $f['returning'] === null ? null : [
                'nuevos_del_periodo_anterior' => $f['returning']['new_previous'],
                'ya_regresaron' => $f['returning']['returned'],
            ],
            'por_barra' => array_map(fn (array $b) => [
                'barra' => $b['title'],
                'consultas' => $b['total'],
                'primera_vez' => $b['first_time'],
                'parcial' => $b['partial'],
            ], $f['buckets']),
            'nota' => '«Primera vez» es la primera consulta de ese paciente con ese médico en el establecimiento (no el tipo de visita capturado). Una barra parcial es el día, semana o mes en curso.',
        ];

        return json_encode($out, JSON_UNESCAPED_UNICODE);
    }
}
