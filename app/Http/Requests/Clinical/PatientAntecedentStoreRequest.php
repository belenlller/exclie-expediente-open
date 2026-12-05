<?php

namespace App\Http\Requests\Clinical;

use Illuminate\Foundation\Http\FormRequest;

class PatientAntecedentStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-clinical') ?? false;
    }

    public function rules(): array
    {
        return [
            'antecedent_type' => [
                'required',
                'in:PATOLOGICO,NO_PATOLOGICO,QUIRURGICO,GINECOLOGICO,HEREDOFAMILIAR',
            ],
            'description' => ['required', 'string'],
            'is_denied' => ['nullable', 'boolean'],
            'since_date' => ['nullable', 'date'],
            'since_text' => ['nullable', 'string', 'max:100'],
            // Gynecological fields (original 6)
            'fur' => ['nullable', 'date'],
            'menarca' => ['nullable', 'integer', 'min:0', 'max:30'],
            'gestas' => ['nullable', 'integer', 'min:0'],
            'partos' => ['nullable', 'integer', 'min:0'],
            'cesareas' => ['nullable', 'integer', 'min:0'],
            'abortos' => ['nullable', 'integer', 'min:0'],
            // Gynecological fields (19 nuevos)
            'ivsa' => ['nullable', 'integer', 'min:0', 'max:99'],
            'mpf' => ['nullable', 'string', 'max:100'],
            'ciclos_regulares' => ['nullable', 'boolean'],
            'duracion_ciclo' => ['nullable', 'integer', 'min:15', 'max:60'],
            'dias_sangrado' => ['nullable', 'integer', 'min:1', 'max:15'],
            'ritmo' => ['nullable', 'string', 'max:50'],
            'dismenorrea' => ['nullable', 'string', 'in:Ninguna,Leve,Moderada,Severa'],
            'lui' => ['nullable', 'string', 'max:255'],
            'embarazos_ectopicos' => ['nullable', 'integer', 'min:0', 'max:20'],
            'fup' => ['nullable', 'date'],
            'fuc' => ['nullable', 'date'],
            'causa_cesarea' => ['nullable', 'string', 'max:255'],
            'fua' => ['nullable', 'date'],
            'lactancia' => ['nullable', 'boolean'],
            'tiempo_lactancia' => ['nullable', 'string', 'max:100'],
            'pap_fecha' => ['nullable', 'date'],
            'pap_resultado' => ['nullable', 'string', 'max:255'],
            'mamografia_fecha' => ['nullable', 'date'],
            'mamografia_resultado' => ['nullable', 'string', 'max:255'],
            'notas_ginecologicas' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
