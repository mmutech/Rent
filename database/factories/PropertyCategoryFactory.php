<?php

namespace Database\Factories;

use App\Models\PropertyCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyCategory>
 */
class PropertyCategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->randomElement([
                'Plaza',
                'Studio Apartment',
                'Duplex',
                'Self Contain',
                'Flat',
                'Mini Flat',
                'Penthouse',
                'Bungalow',
                'Terrace House',
                'Semi-Detached Duplex',
                'Detached Duplex',
                'Mansion',
                'Villa',
                'Apartment',
                'Block of Flats',
                'Office Complex',
                'Shopping Complex',
                'Warehouse',
                'Hostel',
                'Guest House',
                'Serviced Apartment',
                'Commercial Building',
                'Mixed-Use Building',
            ]),
            'description' => $this->faker->sentence(),
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }
}
