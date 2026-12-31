<?php

namespace Database\Seeders;

use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Seeder;

class PropertySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $properties = Property::factory()
            ->count(10)
            ->create();

        $agents = User::role('Agent')->get();

        if ($agents->isEmpty()) {
            return;
        }

        foreach ($properties as $property) {
            $count = min(2, $agents->count());
            $property->agents()->sync($agents->random($count)->pluck('id')->all());
        }
    }
}
