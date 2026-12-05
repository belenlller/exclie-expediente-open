<?php

namespace Database\Factories;

use App\Models\MxState;
use App\Models\Organization;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    protected $model = Patient::class;

    public function definition(): array
    {
        $orgId = Organization::query()->value('id');
        $stateId = MxState::query()->inRandomOrder()->value('id');

        // Mexican first names
        $maleNames = ['José', 'Luis', 'Juan', 'Miguel', 'Carlos', 'Antonio', 'Francisco', 'Alejandro', 'Rafael', 'Pedro', 'Fernando', 'Jorge', 'Roberto', 'Ricardo', 'Eduardo', 'Javier', 'Sergio', 'Manuel', 'Arturo', 'Raúl'];
        $femaleNames = ['María', 'Guadalupe', 'Juana', 'Rosa', 'Ana', 'Patricia', 'Carmen', 'Laura', 'Gabriela', 'Verónica', 'Claudia', 'Silvia', 'Martha', 'Adriana', 'Teresa', 'Leticia', 'Beatriz', 'Margarita', 'Alejandra', 'Isabel'];

        // Mexican last names
        $lastNames = ['García', 'Rodríguez', 'Martínez', 'Hernández', 'López', 'González', 'Pérez', 'Sánchez', 'Ramírez', 'Torres', 'Flores', 'Rivera', 'Gómez', 'Díaz', 'Cruz', 'Morales', 'Reyes', 'Gutiérrez', 'Ortiz', 'Chávez', 'Ruiz', 'Jiménez', 'Mendoza', 'Castillo', 'Vázquez'];

        $sex = $this->faker->randomElement(['M', 'F']);
        $firstName = $sex === 'M'
            ? $this->faker->randomElement($maleNames)
            : $this->faker->randomElement($femaleNames);

        return [
            'organization_id' => $orgId,
            'public_id' => (string) Str::ulid(),
            'profile_photo_path' => null,
            'first_name' => $firstName,
            'paternal_last_name' => $this->faker->randomElement($lastNames),
            'maternal_last_name' => $this->faker->boolean(90) ? $this->faker->randomElement($lastNames) : null,
            'sex' => $sex,
            'birth_date' => $this->faker->dateTimeBetween('-70 years', '-5 years')->format('Y-m-d'),
            'birth_state_id' => $stateId,
            'curp' => null,
            'email' => $this->faker->boolean(60) ? $this->faker->unique()->safeEmail() : null,
            'mobile_phone' => $this->faker->boolean(70) ? $this->faker->numerify('##########') : null,
            'home_phone' => null,
            'marital_status' => $this->faker->boolean(50) ? $this->faker->randomElement(['Soltero', 'Casado', 'Unión libre']) : null,
            'blood_type' => $this->faker->boolean(40) ? $this->faker->randomElement(['O+', 'O-', 'A+', 'A-', 'B+', 'AB+']) : null,
            'occupation' => $this->faker->boolean(60) ? $this->faker->jobTitle() : null,
            'referred_by' => null,
            'affiliation' => null,
            'dependency' => null,
            'address_street' => $this->faker->boolean(60) ? $this->faker->streetName() : null,
            'address_ext_number' => $this->faker->boolean(60) ? (string) $this->faker->buildingNumber() : null,
            'address_int_number' => null,
            'address_neighborhood' => $this->faker->boolean(60) ? $this->faker->citySuffix() : null,
            'address_postal_code' => $this->faker->boolean(60) ? $this->faker->numerify('#####') : null,
            'address_state_id' => $stateId,
            'address_municipality_id' => null,
            'mx_postal_code_id' => null,
            'address_reference' => null,
            'created_by_user_id' => null,
        ];
    }
}
