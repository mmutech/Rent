<?php

namespace Database\Seeders;

use App\Models\Renewal;
use Illuminate\Database\Seeder;

class RenewalSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Renewal::factory()
            ->count(10)
            ->create();
    }
}
