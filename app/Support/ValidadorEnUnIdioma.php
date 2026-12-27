<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * Validador de la aplicación: cada mensaje sale completo en un solo idioma.
 *
 * Los FormRequest dan los nombres de sus campos en español (attributes()), y con la interfaz en inglés o japonés salía «The
 * fecha de la consulta field must be a valid date». Aquí, si el mensaje viene de lang/{idioma}/validation.php, el nombre se
 * cambia por el de lang/{idioma}/atributos.php (la llave es el texto en español); si alguno de los campos que cita no está ahí,
 * sale el mensaje entero en español. Un mensaje escrito por la aplicación, que no viene de validation.php, no se toca. En español no
 * hace nada: es el validador de Laravel tal cual.
 */
final class ValidadorEnUnIdioma extends Validator
{
    private const IDIOMA_DE_LOS_NOMBRES = 'es';

    public function makeReplacements($message, $attribute, $rule, $parameters)
    {
        $idioma = $this->translator->getLocale();
        $citados = $idioma === self::IDIOMA_DE_LOS_NOMBRES ? [] : $this->nombresCitados((string) $attribute, $parameters);
        $linea = $citados === [] || ! is_string($message) ? false : array_search($message, $this->lineas($idioma), true);
        if ($linea === false) {
            return parent::makeReplacements($message, $attribute, $rule, $parameters);
        }

        $deLaPeticion = $this->customAttributes;
        $nombres = (array) $this->translator->get('atributos', [], $idioma, false);
        try {
            if (array_diff($citados, array_keys($nombres)) === []) {
                $this->customAttributes = array_map(fn ($n) => is_string($n) ? $nombres[$n] ?? $n : $n, $deLaPeticion);

                return parent::makeReplacements($message, $attribute, $rule, $parameters);
            }

            $this->translator->setLocale(self::IDIOMA_DE_LOS_NOMBRES);

            return parent::makeReplacements($this->lineas(self::IDIOMA_DE_LOS_NOMBRES)[$linea] ?? $message, $attribute, $rule, $parameters);
        } finally {
            $this->customAttributes = $deLaPeticion;
            $this->translator->setLocale($idioma);
        }
    }

    /**
     * Los nombres que dio la petición y que este mensaje puede citar: el del campo y los de otros campos (after:otro, same:otro).
     *
     * @return list<string>
     */
    private function nombresCitados(string $attribute, mixed $parameters): array
    {
        $nombres = [];
        foreach ([$attribute, ...array_filter((array) $parameters, is_string(...))] as $campo) {
            foreach (array_unique([$campo, $this->getPrimaryAttribute($campo)]) as $llave) {
                if (is_string($this->customAttributes[$llave] ?? null)) {
                    $nombres[] = $this->customAttributes[$llave];
                    break;
                }
            }
        }

        return array_values(array_unique($nombres));
    }

    /** @return array<string, mixed> las líneas de validation.php de ese idioma, sin buscar en otro */
    private function lineas(string $idioma): array
    {
        $lineas = $this->translator->get('validation', [], $idioma, false);

        return is_array($lineas) ? Arr::dot(Arr::except($lineas, ['attributes', 'custom'])) : [];
    }
}
