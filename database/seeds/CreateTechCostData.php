<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CreateTechCostData extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $costType = DB::connection('mysql')
        ->table('CostType')
        ->where('Status', 'Active')
        ->get();

        foreach ($costType as $value) {
            DB::table('CostType')->insert((array) $value);
        }

        $paymentType = DB::connection('mysql')
        ->table('PaymentType')
        ->where('Status', 'Active')
        ->get();

        foreach ($paymentType as $value) {
            DB::table('PaymentType')->insert((array) $value);
        }

        $paymentPeriod = DB::connection('mysql')
        ->table('PaymentPeriod')
        ->where('Status', 'Active')
        ->get();

        foreach ($paymentPeriod as $value) {
            DB::table('PaymentPeriod')->insert((array) $value);
        }

        $paymentPeriodTypeLink = DB::connection('mysql')
        ->table('PaymentTypePaymentPeriodLink')
        ->where('Status', 'Active')
        ->get();

        foreach ($paymentPeriodTypeLink as $value) {
            DB::table('PaymentTypePaymentPeriodLink')->insert((array) $value);
        }

        $costTypePaymentTypeLink = DB::connection('mysql')
        ->table('CostTypePaymentTypeLink')
        ->where('Status', 'Active')
        ->get();

        foreach ($costTypePaymentTypeLink as $value) {
            DB::table('CostTypePaymentTypeLink')->insert((array) $value);
        }

        $costAttributes= DB::connection('mysql')
        ->table('CostTypeAttribute')
        ->where('Status', 'Active')
        ->get();

        foreach ($costAttributes as $value) {
            DB::table('CostTypeAttribute')->insert((array) $value);
        }

        $costTypeAttributeLink= DB::connection('mysql')
        ->table('CostTypeAttributeLink')
        ->where('Status', 'Active')
        ->get();

        foreach ($costTypeAttributeLink as $value) {
            DB::table('CostTypeAttributeLink')->insert((array) $value);
        }

        $techTypeCostTypeLink= DB::connection('mysql')
        ->table('TechTypeCostTypeLink')
        ->where('Status', 'Active')
        ->get();

        foreach ($techTypeCostTypeLink as $value) {
            DB::table('TechTypeCostTypeLink')->insert((array) $value);
        }
    }
}
