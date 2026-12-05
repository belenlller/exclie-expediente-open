<?php

namespace App\Http\Requests\Clinical\Concerns;

/**
 * specialty_data y specialty_visual_data son JSON libres de cada especialidad: un texto vacío dentro de ellos es lo
 * que el médico dejó en esa casilla, no un campo ausente. El middleware global ConvertEmptyStringsToNull los volvía
 * null y guardar una consulta sin tocarla cambiaba su JSON. En peticiones JSON se restauran tal como llegaron.
 */
trait KeepsSpecialtyJsonAsSent
{
    protected function prepareForValidation(): void
    {
        if (! $this->isJson()) {
            return;
        }

        $raw = json_decode((string) $this->getContent(), true);
        if (! is_array($raw)) {
            return;
        }

        foreach (['specialty_data', 'specialty_visual_data'] as $key) {
            if (array_key_exists($key, $raw) && is_array($raw[$key])) {
                $this->merge([$key => $raw[$key]]);
            }
        }
    }
}
