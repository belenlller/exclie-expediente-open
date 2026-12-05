<?php

namespace App\Domain\Specialties\SpecialtySchemas;

class PediatricsSchema extends BaseSchema
{
    public function fields(): array
    {
        return [
            'somatometria_ped.perimetro_cefalico_cm',
            'somatometria_ped.perimetro_toracico_cm',
            'somatometria_ped.perimetro_abdominal_cm',
            'somatometria_ped.talla_cm',
            'somatometria_ped.peso_kg',
            'somatometria_ped.edad_gestacional_semanas',
            'percentiles.peso_edad',
            'percentiles.talla_edad',
            'percentiles.pc_edad',
            'percentiles.imc_edad',
            'percentiles.fuente',
            'alimentacion.tipo',
            'alimentacion.inicio_complementaria',
            'alimentacion.notas',
            'desarrollo_psicomotor.sostiene_cabeza',
            'desarrollo_psicomotor.sedestacion',
            'desarrollo_psicomotor.bipedestacion',
            'desarrollo_psicomotor.deambulacion',
            'desarrollo_psicomotor.lenguaje_primeras_palabras',
            'desarrollo_psicomotor.notas',
        ];
    }

    public function requiredFields(): array
    {
        return [];
    }

    public function numericConstraints(): array
    {
        return [
            'somatometria_ped.peso_kg' => ['min' => 0.1, 'max' => 200],
            'somatometria_ped.talla_cm' => ['min' => 20, 'max' => 220],
            'somatometria_ped.perimetro_cefalico_cm' => ['min' => 20, 'max' => 65],
        ];
    }
}
