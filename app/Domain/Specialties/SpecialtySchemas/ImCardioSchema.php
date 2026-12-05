<?php

namespace App\Domain\Specialties\SpecialtySchemas;

class ImCardioSchema extends BaseSchema
{
    public function fields(): array
    {
        return [
            'factores_riesgo_cv.tabaquismo',
            'factores_riesgo_cv.diabetes',
            'factores_riesgo_cv.hipertension',
            'factores_riesgo_cv.dislipidemia',
            'factores_riesgo_cv.obesidad',
            'factores_riesgo_cv.sedentarismo',
            'factores_riesgo_cv.antecedentes_familiares_cv',
            'perfil_lipidico.colesterol_total',
            'perfil_lipidico.hdl',
            'perfil_lipidico.ldl',
            'perfil_lipidico.trigliceridos',
            'perfil_lipidico.fecha_muestra',
            'medicacion_cronica',
            'clasificacion_nyha',
        ];
    }

    public function requiredFields(): array
    {
        return [
            // Minimal required for cardio consultation
        ];
    }

    public function numericConstraints(): array
    {
        return [
            'perfil_lipidico.colesterol_total' => ['min' => 50, 'max' => 600],
            'perfil_lipidico.hdl' => ['min' => 5, 'max' => 200],
            'perfil_lipidico.ldl' => ['min' => 5, 'max' => 500],
            'perfil_lipidico.trigliceridos' => ['min' => 10, 'max' => 2000],
        ];
    }

    public function derivedFields(): array
    {
        return ['map_pam', 'egfr_ckdepi', 'cv_risk_10y'];
    }
}
