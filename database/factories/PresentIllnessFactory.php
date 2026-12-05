<?php

namespace Database\Factories;

use App\Models\PresentIllness;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PresentIllness>
 */
class PresentIllnessFactory extends Factory
{
    protected $model = PresentIllness::class;

    public function definition(): array
    {
        return [
            'consultation_id' => null,
            'complaint' => $this->faker->sentence(12),
            'onset_date' => $this->faker->boolean(50) ? $this->faker->dateTimeBetween('-2 years', 'now')->format('Y-m-d') : null,
        ];
    }
}
