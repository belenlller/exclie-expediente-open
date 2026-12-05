<?php

namespace Database\Factories;

use App\Models\Doctor;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Doctor>
 */
class DoctorFactory extends Factory
{
    protected $model = Doctor::class;

    public function definition(): array
    {
        $orgId = Organization::query()->value('id');

        return [
            'organization_id' => $orgId,
            'user_id' => null,
            'first_name' => $this->faker->firstName(),
            'paternal_last_name' => $this->faker->lastName(),
            'maternal_last_name' => $this->faker->boolean(70) ? $this->faker->lastName() : null,
            'professional_license' => $this->faker->boolean(60) ? (string) $this->faker->numerify('#######') : null,
            'specialty' => $this->faker->boolean(70) ? $this->faker->randomElement(['Medicina General', 'Pediatría', 'Ginecología', 'Medicina Interna']) : null,
            'phone' => $this->faker->boolean(70) ? $this->faker->numerify('##########') : null,
            'email' => $this->faker->boolean(70) ? $this->faker->unique()->safeEmail() : null,
        ];
    }
}
