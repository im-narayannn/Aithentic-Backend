<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CreateTechTypeTechGroupData extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $techTypes = DB::connection('mysql')
        ->table('TechTypes')
        ->get();

        foreach ($techTypes as $value) {
            DB::table('TechTypes')->insert((array) $value);
        }

        $techGroups = DB::connection('mysql')
        ->table('TechGroup')
        ->get();

        foreach ($techGroups as $value) {
            DB::table('TechGroup')->insert((array) $value);
        }

        $techGroupHierarchy = DB::connection('mysql')
        ->table('TechGroupHierarchy')
        ->where('TechGroupHierarchyStatus', 'Active')
        ->get();

        foreach ($techGroupHierarchy as $value) {
            DB::table('TechGroupHierarchy')->insert((array) $value);
        }

        $statuses = DB::connection('mysql')
        ->table('LifeCycleStatus')
        ->get();

        foreach ($statuses as $value) {
            DB::table('LifeCycleStatus')->insert((array) $value);
        }

        $attributes = DB::connection('mysql')
        ->table('TechAttributes')
        ->get();

        foreach ($attributes as $value) {
            DB::table('TechAttributes')->insert((array) $value);
        }

        $techGroupTechTypeLink = DB::connection('mysql')
        ->table('TechGroup_TechType_Link')
        ->get();

        foreach ($techGroupTechTypeLink as $value) {
            DB::table('TechGroup_TechType_Link')->insert((array) $value);
        }

        $techGroupTechTypeAttributeLink = DB::connection('mysql')
        ->table('TechGroup_TypeTechAttributeLink')
        ->where('Status', 'Active')
        ->get();

        foreach ($techGroupTechTypeAttributeLink as $value) {
            DB::table('TechGroup_TypeTechAttributeLink')->insert((array) $value);
        }

        $techGroupTechAttributeLink = DB::connection('mysql')
        ->table('TechTypeTechAttributeLink')
        ->where('Status', 'Active')
        ->get();

        foreach ($techGroupTechAttributeLink as $value) {
            DB::table('TechTypeTechAttributeLink')->insert((array) $value);
        }
    }
}
