<?php

namespace Database\Factories;

use App\Models\PatientAllergy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientAllergy>
 */
class PatientAllergyFactory extends Factory
{
    protected $model = PatientAllergy::class;

    public function definition(): array
    {
        $pool = [
            ['allergy_type' => 'MEDICAMENTO', 'allergen' => 'Penicilina', 'severity' => 'GRAVE', 'reaction_description' => 'Urticaria generalizada'],
            ['allergy_type' => 'MEDICAMENTO', 'allergen' => 'Sulfas', 'severity' => 'MODERADA', 'reaction_description' => 'Exantema cutáneo'],
            ['allergy_type' => 'ALIMENTO', 'allergen' => 'Mariscos', 'severity' => 'GRAVE', 'reaction_description' => 'Urticaria y edema'],
            ['allergy_type' => 'ALIMENTO', 'allergen' => 'Cacahuate', 'severity' => 'ANAFILAXIA', 'reaction_description' => 'Anafilaxia'],
            ['allergy_type' => 'AMBIENTAL', 'allergen' => 'Polen', 'severity' => 'LEVE', 'reaction_description' => 'Rinitis estacional'],
            ['allergy_type' => 'LATEX', 'allergen' => 'Látex', 'severity' => 'MODERADA', 'reaction_description' => 'Dermatitis de contacto'],
        ];

        return $this->faker->randomElement($pool) + [
            'organization_id' => null,
            'patient_id' => null,
            'is_active' => true,
            'created_by_user_id' => null,
        ];
    }
}
