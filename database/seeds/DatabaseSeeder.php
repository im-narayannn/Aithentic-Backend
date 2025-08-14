<?php

namespace Database\Seeders;

use Database\Seeders\TimezoneSeeder as SeedersTimezoneSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $this->call([
            CreateMasterData::class,
            CreateClientData::class,
            CreateTechTypeTechGroupData::class,
            CreateTechCostData::class,
            CreatePlans::class,
            InitialDataSeeder::class,
            InitialDataSeeder::class,
            InitialDataSeeder::class,
        ]);
    }
}
