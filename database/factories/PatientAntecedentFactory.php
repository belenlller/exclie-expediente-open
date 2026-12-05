<?php

namespace Database\Factories;

use App\Models\PatientAntecedent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientAntecedent>
 */
class PatientAntecedentFactory extends Factory
{
    protected $model = PatientAntecedent::class;

    public function definition(): array
    {
        $type = $this->faker->randomElement([
            'PATOLOGICO',
            'NO_PATOLOGICO',
            'QUIRURGICO',
            'HEREDOFAMILIAR',
        ]);

        $descriptions = [
            'PATOLOGICO' => [
                'Diabetes Mellitus tipo 2',
                'Hipertensión arterial sistémica',
                'Asma bronquial',
                'Gastritis crónica',
                'Hipotiroidismo',
                'Artritis reumatoide',
                'Migraña crónica',
                'Reflujo gastroesofágico',
            ],
            'NO_PATOLOGICO' => [
                'Tabaquismo (10 cigarros/día)',
                'Consumo ocasional de alcohol',
                'Sedentarismo',
                'Dieta alta en carbohidratos',
                'Exposición a polvo y químicos',
                'Estrés laboral crónico',
            ],
            'QUIRURGICO' => [
                'Apendicectomía',
                'Cesárea',
                'Colecistectomía',
                'Herniorrafia inguinal',
                'Amigdalectomía',
                'Cirugía de rodilla (menisco)',
            ],
            'HEREDOFAMILIAR' => [
                'Padre con diabetes',
                'Madre con hipertensión',
                'Abuelo con cáncer de próstata',
                'Hermano con asma',
                'Tía con hipotiroidismo',
                'Abuela con Alzheimer',
            ],
        ];

        return [
            'organization_id' => null,
            'patient_id' => null,
            'antecedent_type' => $type,
            'description' => $this->faker->randomElement($descriptions[$type]),
            'is_denied' => false,
            'since_date' => $this->faker->boolean(60) ? $this->faker->dateTimeBetween('-20 years', '-1 year')->format('Y-m-d') : null,
            'since_text' => $this->faker->boolean(30) ? $this->faker->randomElement(['desde la infancia', 'hace 10 años', 'desde hace 5 años', 'hace 2 años']) : null,
            'created_by_user_id' => null,
        ];
    }

    /**
     * Indicate gynecological antecedent
     */
    public function gynecological(): static
    {
        return $this->state(fn (array $attributes) => [
            'antecedent_type' => 'GINECOLOGICO',
            'description' => 'Antecedentes gineco-obstétricos',
            'menarca' => $this->faker->numberBetween(11, 15),
            'gestas' => $this->faker->numberBetween(0, 5),
            'partos' => $this->faker->numberBetween(0, 3),
            'cesareas' => $this->faker->numberBetween(0, 2),
            'abortos' => $this->faker->numberBetween(0, 1),
            'fur' => $this->faker->dateTimeBetween('-60 days', 'now')->format('Y-m-d'),
        ]);
    }
}
