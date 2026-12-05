<?php

namespace App\Domain\Specialties\SpecialtySchemas;

class GyneObSchema extends BaseSchema
{
    public function fields(): array
    {
        return [
            'ago.fum', 'ago.menarca', 'ago.ivsa', 'ago.mpf', 'ago.ciclos_regulares',
            'ago.duracion_ciclo', 'ago.dias_sangrado', 'ago.pap_reciente',
            'ob.gestas', 'ob.paras', 'ob.cesareas', 'ob.abortos',
            'ob.embarazo_actual', 'ob.sdg', 'ob.fpp', 'ob.trimestre',
            'root.notas_gine',
        ];
    }

    public function requiredFields(): array
    {
        return [];
    }

    public function numericConstraints(): array
    {
        return [
            'ob.gestas' => ['min' => 0, 'max' => 30],
            'ob.paras' => ['min' => 0, 'max' => 30],
            'ob.cesareas' => ['min' => 0, 'max' => 15],
            'ob.abortos' => ['min' => 0, 'max' => 20],
            'ob.sdg' => ['min' => 0, 'max' => 45],
        ];
    }
}
