<?php

namespace Database\Factories;

use App\Models\NextOfKin;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NextOfKin>
 */
class NextOfKinFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => $this->faker->name(),
            'relationship' => $this->faker->randomElement(['Spouse', 'Child', 'Parent', 'Sibling', 'Friend', 'Guardian', 'Other']),
            'phone_number' => $this->faker->phoneNumber(),
            'email' => $this->faker->unique()->safeEmail(),
            'address' => $this->faker->address(),
            'nin' => $this->faker->unique()->numerify('###########'),
            'is_verified' => $this->faker->boolean(50),
        ];
    }
}
