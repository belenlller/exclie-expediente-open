<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\DatosUnidos;

use App\Domain\Demo\Soluciones\SolucionDeMuestra;
use Illuminate\Validation\Rule;

/**
 * Pestaña «¿Cuántos pacientes tengo de verdad?». Enseña una corrida grabada de la pieza `datos-unidos` (Node.js, Python y nodos
 * DICOM, en su propio repositorio): aquí no corre ningún proceso. Lo que se recalcula al cambiar los criterios es PHP (`Cohort`).
 */
final class SolucionDatosUnidos implements SolucionDeMuestra
{
    public const CORRIDA = 'demo-japon/datos-unidos.json';

    public function vista(): string
    {
        return 'demo-japon.soluciones.datos-unidos';
    }

    public function reglas(): array
    {
        return ['view' => ['nullable', 'string', 'in:error,embudo']]
            + array_map(fn (array $valores): array => ['nullable', Rule::in(array_map(strval(...), $valores)), 'max:10'], Cohort::OPTIONS);
    }

    public function datos(array $entrada, string $idioma): array
    {
        $corrida = json_decode((string) file_get_contents(resource_path(self::CORRIDA)), true, 512, JSON_THROW_ON_ERROR);
        $criterios = Cohort::criteria($entrada);

        return [
            'view' => $entrada['view'] ?? 'error', 'criteria' => $criterios, 'options' => Cohort::OPTIONS, 'hidden' => [], 'run' => $corrida,
            'people' => Cohort::funnel($corrida['people'], $criterios), 'numbers' => Cohort::funnel($corrida['by_number'], $criterios),
            'sample_from' => Cohort::SAMPLE_FROM,
        ];
    }
}
