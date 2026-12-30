<?php

namespace Database\Factories;

use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceRequest>
 */
class MaintenanceRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_number' => MaintenanceRequest::generateRequestNumber(),
            'unit_id' => Property::factory(),
            'user_id' => User::factory(),
            'request_type' => $this->faker->randomElement(['Plumbing', 'Electrical', 'Other']),
            'description' => $this->faker->paragraph(),
            'status' => $this->faker->randomElement(['Pending', 'In Progress', 'Completed']),
            'priority' => $this->faker->randomElement(['Low', 'Medium', 'High']),
            'request_date' => $this->faker->dateTimeBetween('-1 month', 'now'),
            'completion_date' => $this->faker->optional()->dateTimeBetween('now', '+1 month'),
        ];
    }
}
