<?php

namespace Database\Factories;

use App\Models\ConsultationDiagnosisCie11;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsultationDiagnosisCie11>
 */
class ConsultationDiagnosisCie11Factory extends Factory
{
    protected $model = ConsultationDiagnosisCie11::class;

    public function definition(): array
    {
        return [
            'organization_id' => null,
            'consultation_id' => null,
            'cie11_code' => $this->faker->randomElement(['BA00', 'CA40.0', '1A00', 'ME84']),
            'cie11_title' => $this->faker->sentence(6),
            'is_primary' => false,
            'notes' => $this->faker->boolean(30) ? $this->faker->sentence(8) : null,
        ];
    }
}
