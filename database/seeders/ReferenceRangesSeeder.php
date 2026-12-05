<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ReferenceRangesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Limpiar tabla
        \DB::table('reference_ranges')->truncate();

        $ranges = [
            // --- GLUCOSA (Ayuno) ---
            [
                'vital_key' => 'glucose', 'age_min_months' => 0, 'age_max_months' => 2400, 'sex' => '*',
                'normal_min' => 70, 'normal_max' => 99,
                'warn_min' => 60, 'warn_max' => 125,
                'critical_min' => 50, 'critical_max' => 200,
                'unit' => 'mg/dL', 'notes' => 'Ayuno general',
            ],

            // --- TEMPERATURA ---
            [
                'vital_key' => 'temp', 'age_min_months' => 0, 'age_max_months' => 2400, 'sex' => '*',
                'normal_min' => 36.1, 'normal_max' => 37.2,
                'warn_min' => 35.5, 'warn_max' => 38.0,
                'critical_min' => 34.5, 'critical_max' => 40.0,
                'unit' => '°C', 'notes' => 'Axilar',
            ],

            // --- FC (Frecuencia Cardiaca) ---
            // 0-1 año (0-12 meses)
            [
                'vital_key' => 'hr', 'age_min_months' => 0, 'age_max_months' => 12, 'sex' => '*',
                'normal_min' => 100, 'normal_max' => 160,
                'warn_min' => 80, 'warn_max' => 180,
                'unit' => 'lpm', 'notes' => 'Lactante',
            ],
            // 1-5 años (13-60 meses)
            [
                'vital_key' => 'hr', 'age_min_months' => 13, 'age_max_months' => 60, 'sex' => '*',
                'normal_min' => 80, 'normal_max' => 140,
                'warn_min' => 70, 'warn_max' => 160,
                'unit' => 'lpm', 'notes' => 'Preescolar',
            ],
            // 6-12 años (61-144 meses)
            [
                'vital_key' => 'hr', 'age_min_months' => 61, 'age_max_months' => 144, 'sex' => '*',
                'normal_min' => 70, 'normal_max' => 120,
                'warn_min' => 60, 'warn_max' => 140,
                'unit' => 'lpm', 'notes' => 'Escolar',
            ],
            // >12 años
            [
                'vital_key' => 'hr', 'age_min_months' => 145, 'age_max_months' => 2400, 'sex' => '*',
                'normal_min' => 60, 'normal_max' => 100,
                'warn_min' => 50, 'warn_max' => 120,
                'unit' => 'lpm', 'notes' => 'Adolescente/Adulto',
            ],

            // --- FR (Frecuencia Respiratoria) ---
            // Adulto
            [
                'vital_key' => 'rr', 'age_min_months' => 145, 'age_max_months' => 2400, 'sex' => '*',
                'normal_min' => 12, 'normal_max' => 20,
                'warn_min' => 10, 'warn_max' => 24,
                'unit' => 'rpm', 'notes' => 'Adulto',
            ],

            // --- SpO2 ---
            [
                'vital_key' => 'spo2', 'age_min_months' => 0, 'age_max_months' => 2400, 'sex' => '*',
                'normal_min' => 95, 'normal_max' => 100,
                'warn_min' => 92, 'warn_max' => 100,
                'critical_min' => 88, 'critical_max' => 100,
                'unit' => '%', 'notes' => 'General',
            ],

            // --- TA (Presión Arterial - Adulto Sistólica) ---
            [
                'vital_key' => 'bp_sys', 'age_min_months' => 216, 'age_max_months' => 2400, 'sex' => '*', // >18 años
                'normal_min' => 90, 'normal_max' => 120,
                'warn_min' => 80, 'warn_max' => 140,
                'unit' => 'mmHg', 'notes' => 'JNC 8',
            ],
            // TA Diastólica
            [
                'vital_key' => 'bp_dia', 'age_min_months' => 216, 'age_max_months' => 2400, 'sex' => '*',
                'normal_min' => 60, 'normal_max' => 80,
                'warn_min' => 50, 'warn_max' => 90,
                'unit' => 'mmHg', 'notes' => 'JNC 8',
            ],
        ];

        foreach ($ranges as $range) {
            \App\Models\ReferenceRange::create($range);
        }

        // --- SCORE WEIGHTS ---
        \DB::table('score_weights')->truncate();
        $weights = [
            ['system' => 'metabolic', 'vital_key' => 'bmi', 'weight' => 0.45],
            ['system' => 'metabolic', 'vital_key' => 'glucose', 'weight' => 0.55],
            ['system' => 'respiratory', 'vital_key' => 'rr', 'weight' => 0.40],
            ['system' => 'respiratory', 'vital_key' => 'spo2', 'weight' => 0.60],
        ];

        foreach ($weights as $w) {
            \App\Models\Clinical\ScoreWeight::create($w);
        }
    }
}
