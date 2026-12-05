<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    protected $model = Appointment::class;

    public function definition(): array
    {
        // Working hours: 9:00 AM - 6:00 PM
        $hour = $this->faker->numberBetween(9, 17);
        $minute = $this->faker->randomElement([0, 30]);

        $start = $this->faker->dateTimeBetween('-3 days', '+4 days')
            ->setTime($hour, $minute, 0);

        $end = (clone $start)->modify('+1 hour');

        return [
            'user_id' => User::query()->value('id'),
            'patient_id' => null, // Will be set by seeder
            'consultation_id' => null,
            'appointment_type_id' => null,
            'patient_name' => null, // Will be set by seeder
            'title' => $this->faker->randomElement([
                'Consulta General',
                'Revisión',
                'Control',
                'Primera Vez',
                'Seguimiento',
            ]),
            'start' => $start,
            'end' => $end,
            'status' => Appointment::STATUS_SCHEDULED,
            'notes' => $this->faker->boolean(30) ? $this->faker->sentence() : null,
            'color' => '#3B82F6', // Blue for scheduled
            'phone' => $this->faker->boolean(70) ? $this->faker->numerify('##########') : null,
            'referred_by' => null,
            'cargo' => $this->faker->boolean(50) ? $this->faker->randomFloat(2, 300, 1500) : null,
        ];
    }

    /**
     * Indicate that the appointment is finished
     */
    public function finished(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Appointment::STATUS_FINISHED,
            'color' => '#6B7280', // Gray for finished
        ]);
    }

    /**
     * Indicate that the appointment is confirmed
     */
    public function confirmed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Appointment::STATUS_CONFIRMED,
            'color' => '#10B981', // Green for confirmed
        ]);
    }

    /**
     * Set a specific date and time for the appointment
     */
    public function at(\DateTime $dateTime): static
    {
        return $this->state(function (array $attributes) use ($dateTime) {
            $end = (clone $dateTime)->modify('+1 hour');

            return [
                'start' => $dateTime,
                'end' => $end,
            ];
        });
    }
}
