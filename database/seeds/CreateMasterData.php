<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CreateMasterData extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $languageData = DB::connection('mysql')
            ->table('Language')
            ->select('LanguageName')
            ->get();

        foreach ($languageData as $value) {
            DB::table('Language')->insert((array) $value);
        }

        $timezoneData = DB::connection('mysql')
            ->table('TimeZone')
            ->select('Name', 'TzValue')
            ->get();

        foreach ($timezoneData as $value) {
            DB::table('TimeZone')->insert((array) $value);
        }

        $currencyData = DB::connection('mysql')
            ->table('Currency')
            ->select('Name', 'CurrencyCode', 'CurrencyValue')
            ->get();

        foreach ($currencyData as $value) {
            DB::table('Currency')->insert((array) $value);
        }

        $addressType = DB::connection('mysql')
            ->table('AddressType')
            ->select('AddressTypeName', 'AddressTypeStatus')
            ->get();

        foreach ($addressType as $value) {
            DB::table('AddressType')->insert((array) $value);
        }

        $dateFormats = DB::connection('mysql')
            ->table('DateFormat')
            ->get();

        foreach ($dateFormats as $value) {
            DB::table('DateFormat')->insert((array) $value);
        }

        $country = DB::connection('mysql')
            ->table('Country')
            ->where('CountryName', 'United States')
            ->first();

        DB::table('Country')->insert((array) $country);

        $states = DB::connection('mysql')
            ->table('States')
            ->where('CountryId', $country->CountryId)
            ->get();

        foreach ($states as $value) {
            DB::table('States')->insert((array) $value);

            $cities = DB::connection('mysql')
                ->table('City')
                ->where('StatesId', $value->StatesId)
                ->first();

            DB::table('City')->insert((array) $cities);
        }

        $emailTemplates =  DB::connection('mysql')
            ->table('Template')
            ->get();

        foreach ($emailTemplates as $value) {
            DB::table('Template')->insert((array) $value);
        }

        $alertSources =  DB::connection('mysql')
            ->table('AlertSourceType')
            ->get();

        foreach ($alertSources as $value) {
            DB::table('AlertSourceType')->insert((array) $value);
        }

        $alertTemplates =  DB::connection('mysql')
            ->table('AlertTemplate')
            ->get();

        foreach ($alertTemplates as $value) {
            DB::table('AlertTemplate')->insert((array) $value);
        }

        // Add 50 brands from BrandTable
        $brands = DB::connection('mysql')
            ->table('Brand')
            ->where('ClientId', ADMIN_CLIENT_ID)
            ->inRandomOrder()
            ->limit(50)
            ->get();

        DB::statement('PRAGMA foreign_keys = OFF');

        foreach ($brands as $brand) {
            // Insert the brand into the BrandTable
            DB::table('Brand')->insert((array) $brand);

            // Randomly select one product associated with the brand from BrandProductMaster
            $product = DB::connection('mysql')
                ->table('BrandProductMaster')
                ->where('BrandId', $brand->BrandId)
                ->first();
                
            if ($product) {
                // Insert the selected product into the BrandProductMaster table
                DB::table('BrandProductMaster')->insert((array) $product);
            }

            $companyBrand = DB::connection('mysql')
            ->table('CompanyBrand')
            ->where('BrandId', $brand->BrandId)
            ->first();
            DB::table('CompanyBrand')->insert((array) $companyBrand);
        }

        $software = DB::connection('mysql_ocs')
            ->table('software')
            ->limit(10)
            ->get();

        foreach ($software as $value) {
            DB::table('software')->insert((array) $value);

            $accounts = DB::connection('mysql_ocs')
                ->table('accountinfo')
                ->where('HARDWARE_ID', $value->HARDWARE_ID)
                ->first();

            DB::table('accountinfo')->insertOrIgnore((array) $accounts);
        }
    }
}
