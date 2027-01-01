<?php

namespace Database\Factories;

use App\Models\AppointmentType;
use App\Models\AppointmentTypeDate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppointmentTypeDate>
 */
class AppointmentTypeDateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'appointment_type_id' => AppointmentType::factory()->withCalendar(),
            'date' => fake()->unique()->dateTimeBetween('+1 day', '+6 months')->format('Y-m-d'),
        ];
    }
}
