<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VitalSignsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Reference Ranges
        // Clear existing to avoid duplicates if re-run
        DB::table('reference_ranges')->truncate();

        $ranges = [
            // --- GLUCOSE ---
            [
                'vital_key' => 'glucose',
                'age_min_months' => 0, 'age_max_months' => 1200, 'sex' => '*',
                'normal_min' => 70, 'normal_max' => 99,
                'warn_min' => 100, 'warn_max' => 125, // Pre-diabetes
                'critical_min' => 50, 'critical_max' => 300,
                'source' => 'ADA',
            ],

            // --- BMI (Adults 18+) ---
            [
                'vital_key' => 'bmi',
                'age_min_months' => 216, 'age_max_months' => 1200, 'sex' => '*',
                'normal_min' => 18.5, 'normal_max' => 24.9,
                'warn_min' => 25.0, 'warn_max' => 29.9, // Overweight
                'critical_min' => 0, 'critical_max' => 60,
                'source' => 'WHO',
            ],

            // --- BLOOD PRESSURE (Adults) ---
            [
                'vital_key' => 'bp_sys',
                'age_min_months' => 216, 'age_max_months' => 1200, 'sex' => '*',
                'normal_min' => 90, 'normal_max' => 120,
                'warn_min' => 121, 'warn_max' => 139,
                'critical_min' => 180, 'critical_max' => 300, // Hypertensive Crisis
                'source' => 'AHA',
            ],
            [
                'vital_key' => 'bp_dia',
                'age_min_months' => 216, 'age_max_months' => 1200, 'sex' => '*',
                'normal_min' => 60, 'normal_max' => 80,
                'warn_min' => 81, 'warn_max' => 89,
                'critical_min' => 120, 'critical_max' => 200,
                'source' => 'AHA',
            ],

            // --- OXYGEN SATURATION ---
            [
                'vital_key' => 'oxygen_saturation',
                'age_min_months' => 0, 'age_max_months' => 1200, 'sex' => '*',
                'normal_min' => 95, 'normal_max' => 100,
                'warn_min' => 90, 'warn_max' => 94,
                'critical_min' => 0, 'critical_max' => 89,
                'source' => 'Mayo Clinic',
            ],

            // --- HEART RATE (Adults) ---
            [
                'vital_key' => 'heart_rate',
                'age_min_months' => 216, 'age_max_months' => 1200, 'sex' => '*',
                'normal_min' => 60, 'normal_max' => 100,
                'warn_min' => 101, 'warn_max' => 120,
                'critical_min' => 0, 'critical_max' => 220,
                'source' => 'AHA',
            ],
            // --- HEART RATE (Infants 0-12m) ---
            [
                'vital_key' => 'heart_rate',
                'age_min_months' => 0, 'age_max_months' => 12, 'sex' => '*',
                'normal_min' => 80, 'normal_max' => 160,
                'warn_min' => 161, 'warn_max' => 180,
                'critical_min' => 0, 'critical_max' => 300,
                'source' => 'PALS',
            ],
        ];

        DB::table('reference_ranges')->insert($ranges);

        // 2. Score Weights
        DB::table('score_weights')->truncate();

        $weights = [
            // Metabolic Health Score (fuente de verdad: ReferenceRangesSeeder)
            ['system' => 'metabolic', 'vital_key' => 'bmi', 'weight' => 0.45],
            ['system' => 'metabolic', 'vital_key' => 'glucose', 'weight' => 0.55],
            // bp_sys y bp_dia no participan en el score metabólico (ver ReferenceRangesSeeder)
        ];

        DB::table('score_weights')->insert($weights);
    }
}
