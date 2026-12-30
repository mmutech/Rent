<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = $this->faker->dateTimeBetween('-1 month', '+1 month');

        return [
            'booking_reference' => Booking::generateBookingReference(),
            'user_id' => User::factory(),
            'property_id' => Property::factory(),
            'agent_id' => null,
            'start_date' => $startDate,
            'end_date' => $this->faker->dateTimeBetween($startDate, '+2 months'),
            'status' => $this->faker->randomElement(['Pending', 'Confirmed', 'Cancelled']),
            'total_price' => $this->faker->randomFloat(2, 100, 1000),
            'updated_by' => null,
        ];
    }
}
