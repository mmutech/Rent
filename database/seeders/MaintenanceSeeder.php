<?php

namespace Database\Seeders;

use App\Models\MaintenanceRequest;
use Illuminate\Database\Seeder;

class MaintenanceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        MaintenanceRequest::factory()
            ->count(10)
            ->create();
    }
}
