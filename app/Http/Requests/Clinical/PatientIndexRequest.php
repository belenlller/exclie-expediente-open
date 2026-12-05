<?php

namespace App\Http\Requests\Clinical;

use App\Domain\Identity\DTOs\PatientListFiltersDTO;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Lista de pacientes (/v2/patients). El término llega por la URL (`search`), que es lo que manda la barra
 * superior; la lista ya no tiene buscador propio.
 *
 * Los filtros vienen de enlaces y marcadores: un valor desconocido se descarta en vez de responder con error,
 * para que una URL vieja (por ejemplo, con el filtro de tipo de sangre que ya no existe) siga abriendo la lista.
 */
class PatientIndexRequest extends FormRequest
{
    public const MAX_PAGE = 100000;

    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $search = $this->input('search');
        $sex = $this->input('sex');
        $ageGroup = $this->input('age_group');
        $page = $this->input('page');

        $this->merge([
            'search' => is_string($search) ? mb_substr(trim($search), 0, 100) : null,
            'sex' => is_string($sex) && in_array($sex, PatientListFiltersDTO::SEXES, true) ? $sex : null,
            'age_group' => is_string($ageGroup) && in_array($ageGroup, PatientListFiltersDTO::AGE_GROUPS, true) ? $ageGroup : null,
            // Como el resolvedor de páginas de Laravel: entero válido o la 1. Con tope, para que una URL fabricada
            // (`page=99999999999999999999`) no desborde el cálculo del OFFSET; la Action la acomoda a la última página.
            'page' => min(self::MAX_PAGE, filter_var(is_scalar($page) ? $page : null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1),
        ]);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'sex' => ['nullable', 'in:'.implode(',', PatientListFiltersDTO::SEXES)],
            'age_group' => ['nullable', 'in:'.implode(',', PatientListFiltersDTO::AGE_GROUPS)],
            'page' => ['integer', 'min:1'],
        ];
    }
}
