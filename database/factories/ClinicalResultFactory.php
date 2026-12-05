<?php

namespace Database\Factories;

use App\Models\ClinicalResult;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicalResult>
 */
class ClinicalResultFactory extends Factory
{
    protected $model = ClinicalResult::class;

    public function definition(): array
    {
        return [
            'organization_id' => null,
            'patient_id' => null,
            'consultation_id' => null,
            'title' => $this->faker->randomElement(['Biometría hemática', 'Glucosa', 'Radiografía', 'EGO']),
            'result_text' => $this->faker->boolean(60) ? $this->faker->paragraph() : null,
            'numeric_value' => $this->faker->boolean(40) ? $this->faker->randomFloat(4, 0.1, 200.0) : null,
            'unit' => $this->faker->boolean(40) ? $this->faker->randomElement(['mg/dL', 'mmol/L', '%', 'g/dL']) : null,
            'reference_range' => $this->faker->boolean(40) ? $this->faker->randomElement(['70-110', '3.5-5.5', '12-16']) : null,
            'observed_at' => $this->faker->boolean(70) ? $this->faker->dateTimeBetween('-30 days', 'now')->format('Y-m-d H:i:s') : null,
            'file_id' => null,
            'created_by_user_id' => null,
        ];
    }
}
