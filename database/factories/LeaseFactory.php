<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lease>
 */
class LeaseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference_number' => Lease::generateLeaseReference(),
            'booking_id' => Booking::factory(),
            'lease_type' => 'Rental',
            'terms_and_conditions' => $this->faker->paragraph(),
            'payment_frequency' => $this->faker->randomElement(['Monthly', 'Quarterly', 'Annually']),
            'status' => $this->faker->randomElement(['Draft', 'Completed', 'Terminated', 'Expired']),
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }
}
