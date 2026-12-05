<?php

namespace Database\Seeders;

use App\Models\ObservationType;
use Illuminate\Database\Seeder;

class ObservationTypesSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            // ── Generales (specialty_code = null) ──
            ['code' => 'weight_kg',        'name' => 'Peso',                    'unit' => 'kg',     'specialty_code' => null,        'chart_hint' => 'line', 'normal_ranges' => null],
            ['code' => 'height_m',         'name' => 'Talla',                   'unit' => 'm',      'specialty_code' => null,        'chart_hint' => 'line', 'normal_ranges' => null],
            ['code' => 'bmi',              'name' => 'IMC',                     'unit' => 'kg/m²',  'specialty_code' => null,        'chart_hint' => 'line', 'normal_ranges' => ['min' => 18.5, 'max' => 24.9]],

            // ── Cardiología / Medicina Interna ──
            ['code' => 'sbp',              'name' => 'Presión arterial sistólica',  'unit' => 'mmHg',   'specialty_code' => 'im_cardio', 'chart_hint' => 'line', 'normal_ranges' => ['min' => 90, 'max' => 120]],
            ['code' => 'dbp',              'name' => 'Presión arterial diastólica', 'unit' => 'mmHg',   'specialty_code' => 'im_cardio', 'chart_hint' => 'line', 'normal_ranges' => ['min' => 60, 'max' => 80]],
            ['code' => 'hr',               'name' => 'Frecuencia cardíaca',         'unit' => 'lpm',    'specialty_code' => 'im_cardio', 'chart_hint' => 'line', 'normal_ranges' => ['min' => 60, 'max' => 100]],
            ['code' => 'glucose_capillary', 'name' => 'Glucosa capilar',             'unit' => 'mg/dL',  'specialty_code' => 'im_cardio', 'chart_hint' => 'line', 'normal_ranges' => ['min' => 70, 'max' => 100]],
            ['code' => 'hba1c',            'name' => 'Hemoglobina glucosilada',     'unit' => '%',      'specialty_code' => 'im_cardio', 'chart_hint' => 'line', 'normal_ranges' => ['min' => 4.0, 'max' => 5.6, 'targetMax' => 7.0]],
            ['code' => 'creatinine',       'name' => 'Creatinina sérica',           'unit' => 'mg/dL',  'specialty_code' => 'im_cardio', 'chart_hint' => 'line', 'normal_ranges' => ['min' => 0.6, 'max' => 1.2]],
            ['code' => 'chol_total',       'name' => 'Colesterol total',            'unit' => 'mg/dL',  'specialty_code' => 'im_cardio', 'chart_hint' => 'bar',  'normal_ranges' => ['max' => 200]],
            ['code' => 'hdl',              'name' => 'Colesterol HDL',              'unit' => 'mg/dL',  'specialty_code' => 'im_cardio', 'chart_hint' => 'bar',  'normal_ranges' => ['min' => 40]],
            ['code' => 'ldl',              'name' => 'Colesterol LDL',              'unit' => 'mg/dL',  'specialty_code' => 'im_cardio', 'chart_hint' => 'bar',  'normal_ranges' => ['max' => 100]],
            ['code' => 'triglycerides',    'name' => 'Triglicéridos',               'unit' => 'mg/dL',  'specialty_code' => 'im_cardio', 'chart_hint' => 'bar',  'normal_ranges' => ['max' => 150]],

            // ── Derivados (calculados) ──
            ['code' => 'map_pam',          'name' => 'Presión arterial media (PAM)', 'unit' => 'mmHg',  'specialty_code' => 'im_cardio', 'chart_hint' => 'line', 'normal_ranges' => ['min' => 70, 'max' => 105]],
            ['code' => 'egfr_ckdepi',      'name' => 'TFG estimada (CKD-EPI)',       'unit' => 'mL/min/1.73m²', 'specialty_code' => 'im_cardio', 'chart_hint' => 'line', 'normal_ranges' => ['min' => 90]],
            ['code' => 'cv_risk_10y',      'name' => 'Riesgo CV 10 años (Framingham)', 'unit' => '%',   'specialty_code' => 'im_cardio', 'chart_hint' => 'line', 'normal_ranges' => ['max' => 10, 'targetMax' => 20]],

            // ── Temperatura y oximetría (generales) ──
            ['code' => 'temperature_c',    'name' => 'Temperatura',              'unit' => '°C',    'specialty_code' => null,        'chart_hint' => 'line', 'normal_ranges' => ['min' => 36.1, 'max' => 37.2]],
            ['code' => 'oxygen_saturation', 'name' => 'Saturación de oxígeno',    'unit' => '%',     'specialty_code' => null,        'chart_hint' => 'line', 'normal_ranges' => ['min' => 95, 'max' => 100]],
            ['code' => 'respiratory_rate', 'name' => 'Frecuencia respiratoria',  'unit' => 'rpm',   'specialty_code' => null,        'chart_hint' => 'line', 'normal_ranges' => ['min' => 12, 'max' => 20]],
        ];

        foreach ($types as $data) {
            $normalRanges = $data['normal_ranges'];
            unset($data['normal_ranges']);

            ObservationType::updateOrCreate(
                ['code' => $data['code']],
                array_merge($data, [
                    'value_type' => 'number',
                    'normal_ranges' => $normalRanges ? json_encode($normalRanges) : null,
                ])
            );
        }

        $this->command->info('✅ '.count($types).' tipos de observación insertados/actualizados.');
    }
}
