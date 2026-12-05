<?php

namespace Database\Factories;

use App\Models\ConsultationDiagnosisCustom;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsultationDiagnosisCustom>
 */
class ConsultationDiagnosisCustomFactory extends Factory
{
    protected $model = ConsultationDiagnosisCustom::class;

    public function definition(): array
    {
        return [
            'organization_id' => null,
            'consultation_id' => null,
            'title' => $this->faker->sentence(6),
            'notes' => $this->faker->boolean(30) ? $this->faker->sentence(8) : null,
        ];
    }
}
