<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CountryStateCityCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:region';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'create country, state, city missing data';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $data = json_decode(file_get_contents(base_path().'/data/countries_states_cities.json'));
        $dbCountries = \DB::table('Country')->get();
        foreach($data as $jsonCountry) {
            if(in_array($jsonCountry->name, $dbCountries->pluck('CountryName')->toArray())) {
                $countryId = \DB::table('Country')->where('CountryName', $jsonCountry->name)->first()->CountryId;
                $dbStates = \DB::table('States')->where('CountryId', $countryId)->get();
                foreach($jsonCountry->states as $jsonState) {
                    if(in_array($jsonState->name, $dbStates->pluck('StateName')->toArray())) {
                        $stateId = \DB::table('States')->where('StateName', $jsonState->name)->first()->StatesId;
                        $dbCities = \DB::table('City')->where('StatesId', $stateId)->get();
                        foreach($jsonState->cities as $jsonCity) {
                            if(!in_array($jsonCity->name, $dbCities->pluck('CityName')->toArray())) {
                                \DB::table('City')->insert(['CityName' => $jsonCity->name, 'StatesId' => $stateId]);
                            }
                        }
                    } else {
                        $stateId = \DB::table('States')->insertGetId(['StateName' => $jsonState->name, 'CountryId' => $countryId]);
                        foreach($jsonState->cities as $jsonCity) {
                            \DB::table('City')->insert(['CityName' => $jsonCity->name, 'StatesId' => $stateId]);
                        }
                    }
                }
            } else {
                $countryId = \DB::table('Country')->insertGetId(['CountryName' => $jsonCountry->name, 'Phonecode' => $jsonCountry->phone_code, 'SortName' => $jsonCountry->iso2]);
                foreach($jsonCountry->states as $jsonState) {
                    $stateId = \DB::table('States')->insertGetId(['StateName' => $jsonState->name, 'CountryId' => $countryId]);
                    foreach($jsonState->cities as $jsonCity) {
                        \DB::table('City')->insert(['CityName' => $jsonCity->name, 'StatesId' => $stateId]);
                    }
                }
            }
        }
    }
}
