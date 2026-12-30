<?php

namespace Database\Seeders;

use App\Models\Compound;
use Illuminate\Database\Seeder;

class CompoundSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Compound::factory()
            ->count(10)
            ->create();
    }
}
