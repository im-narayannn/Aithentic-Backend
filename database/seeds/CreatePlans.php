<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CreatePlans extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $planType = DB::connection('mysql')
        ->table('PlanType')
        ->get();

        foreach ($planType as $value) {
            DB::table('PlanType')->insert((array) $value);
        }

        $plans = DB::connection('mysql')
        ->table('Plan')
        ->where('PlanStatus', 'Active')
        ->get();

        foreach ($plans as $value) {
            DB::table('Plan')->insert((array) $value);
        }

        $planSlots = DB::connection('mysql')
        ->table('PlanSlot')
        ->where('PlanSlotStatus', 'Active')
        ->get();

        foreach ($planSlots as $value) {
            DB::table('PlanSlot')->insert((array) $value);
        }
    }
}
