<?php

namespace App\Mcp\Concerns;

use App\Mcp\Exceptions\ToolArgumentException;
use Laravel\Mcp\Request;

/**
 * Argumentos de las herramientas MCP como tipos simples, revisados antes de llegar a la base.
 *
 * $request->string() devuelve un Stringable, que es un objeto: «empty($x)» nunca es verdadero, «$x ?: null» nunca da
 * null y «(float) $x» lanza «Object of class Stringable could not be converted to float». Por eso create-consultation y
 * update-consultation fallaban en cualquier llamada y los obligatorios vacíos pasaban como presentes (2026-11-29).
 *
 * Los errores son ToolArgumentException con el nombre del campo y el rango, nunca el valor recibido: un valor fuera
 * de rango que llegaba a la base devolvía el SQL con el contenido clínico (revisión del 2026-11-29).
 */
trait ReadsToolArguments
{
    /** Texto recortado; null si no vino, no es texto o quedó vacío. Con $maxLength, más largo es un error. */
    protected function textArgument(Request $request, string $key, ?int $maxLength = null): ?string
    {
        $value = $request->get($key);

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($maxLength !== null && mb_strlen($value) > $maxLength) {
            throw new ToolArgumentException("\"{$key}\" es demasiado largo: máximo {$maxLength} caracteres.");
        }

        return $value === '' ? null : $value;
    }

    /** Número decimal; acepta texto con punto o coma decimal («36.5», «36,5»). null si no vino o vino vacío. */
    protected function decimalArgument(Request $request, string $key): ?float
    {
        $value = $request->get($key);

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value)) {
            $normalized = str_replace(',', '.', trim($value));
            if (is_numeric($normalized)) {
                return (float) $normalized;
            }
        }

        throw new ToolArgumentException("El valor de \"{$key}\" no es un número; usa punto decimal, por ejemplo \"36.5\".");
    }

    /** Número entero; null si no vino, vino vacío o es 0 (así lo trataban las herramientas: 0 es «sin dato»). */
    protected function integerArgument(Request $request, string $key): ?int
    {
        $number = $this->decimalArgument($request, $key);

        if ($number === null || $number == 0.0) {
            return null;
        }

        if (floor($number) !== $number) {
            throw new ToolArgumentException("El valor de \"{$key}\" debe ser un número entero.");
        }

        return (int) $number;
    }

    /**
     * Signos vitales con los rangos del formulario web (ConsultationStoreRequest::rules, pulse a height_m). Lo que no
     * vino queda null.
     *
     * @return array{pulse: ?int, bp_systolic: ?int, bp_diastolic: ?int, respiratory_rate: ?int, temperature_c: ?float,
     *               oxygen_saturation: ?int, glucose_mg_dl: ?int, weight_kg: ?float, height_m: ?float}
     */
    protected function vitalSignArguments(Request $request): array
    {
        $vitals = [];

        foreach (self::vitalSignRanges() as $key => [$min, $max, $isInteger]) {
            $value = $isInteger ? $this->integerArgument($request, $key) : $this->decimalArgument($request, $key);

            if ($value !== null && ($value < $min || $value > $max)) {
                throw new ToolArgumentException("\"{$key}\" está fuera de rango: debe estar entre {$min} y {$max}.");
            }

            $vitals[$key] = $value;
        }

        return $vitals;
    }

    /** IMC a partir de peso y talla, con el rango del formulario (0 a 100). null si falta alguno. */
    protected function bodyMassIndex(float|string|null $weightKg, float|string|null $heightM): ?float
    {
        $weight = (float) $weightKg;
        $height = (float) $heightM;

        if ($weight <= 0 || $height <= 0) {
            return null;
        }

        $bmi = round($weight / ($height * $height), 1);

        if ($bmi > 100) {
            throw new ToolArgumentException('El IMC que resulta de "weight_kg" y "height_m" está fuera de rango (máximo 100): revisa peso y talla (la talla va en metros).');
        }

        return $bmi;
    }

    /** Tipo de visita: PRIMERA_VEZ o SUBSECUENTE (la columna es un ENUM); null si no vino. */
    protected function visitKindArgument(Request $request): ?string
    {
        $value = $this->textArgument($request, 'visit_kind');

        if ($value === null) {
            return null;
        }

        $value = strtoupper($value);
        if (! in_array($value, ['PRIMERA_VEZ', 'SUBSECUENTE'], true)) {
            throw new ToolArgumentException('"visit_kind" debe ser PRIMERA_VEZ o SUBSECUENTE.');
        }

        return $value;
    }

    /** @return array<string, array{0: int|float, 1: int|float, 2: bool}> campo => [mínimo, máximo, entero] */
    private static function vitalSignRanges(): array
    {
        return [
            'pulse' => [0, 300, true],
            'bp_systolic' => [0, 300, true],
            'bp_diastolic' => [0, 200, true],
            'respiratory_rate' => [0, 100, true],
            'temperature_c' => [30, 45, false],
            'oxygen_saturation' => [0, 100, true],
            'glucose_mg_dl' => [0, 1000, true],
            'weight_kg' => [0, 500, false],
            'height_m' => [0, 3, false],
        ];
    }
}
