<?php

namespace App\Console\Commands;

use Illuminate\Support\Facades\Http;



use App\Models\Cities;
use App\Models\Countries;
use App\Models\State;
use Illuminate\Console\Command;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;

class GetLatestCountriesStatesCitiesData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:GetLatestCountriesStatesCitiesData';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = "Get latest data of country, states and cities";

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
        try {
            $updatedItems = [];
            $baseUrl = config('app.country_state_city_api_url');
            $httpHeaders = Http::withHeaders(['X-CSCAPI-KEY' => config('app.country_state_city_api_key')]);
            $getLatestCountriesFromAPI = $httpHeaders->retry(10, 10000)->get($baseUrl . 'countries')->collect();
            $getCountriesFromDB = Countries::get();
            $getStatesFromDB = State::get();
            $getCitiesFromDB = Cities::get();
            foreach ($getLatestCountriesFromAPI as $country) {
                $data = $getCountriesFromDB->where('CountryName', $country['name']);
                if (!count($data)) {
                    $getLatestCountryDetails = $httpHeaders->get($baseUrl . 'countries/' . $country['iso2'])->collect();
                    Countries::updateOrCreate(['Sortname' => $country['iso2']], [
                        'CountryId' => $country['id'],
                        'CountryName' => $country['name'],
                        'Phonecode' => str_replace(['+', '-'], '', $getLatestCountryDetails['phonecode']),
                    ]);
                    $updatedItems['Countries'][] = 'Country Name:-' . $country['name'];
                }

                // States 
                $getLatestStatesFromAPI = $httpHeaders->retry(10, 10000)->get($baseUrl . 'countries/' . $country['iso2'] . '/states')->collect();
                foreach ($getLatestStatesFromAPI as $state) {
                    if (!$getStatesFromDB->where('StateName', $state['name'])->count()) {
                        // Create new state
                        $stateData[] = [
                            'StateName' => $state['name'],
                            'CountryId' => $country['id'],
                        ];
                        $updatedItems['States'][] = 'State Name:-' . $state['name'] . " Country Id:- " . $country['id'];
                    }

                    // Cities
                    $getLatestCitiesFromAPI = $httpHeaders->retry(10, 10000)->get($baseUrl . 'countries/' . $country['iso2'] . '/states/' . $state['iso2'] . '/cities');
                    $getLatestCitiesFromAPI = $getLatestCitiesFromAPI->collect();
                    if ($getLatestCitiesFromAPI->count()) {
                        foreach ($getLatestCitiesFromAPI as $city) {
                            if (!$getCitiesFromDB->where('CityName', $city['name'])->count()) {
                                $stateId = $getStatesFromDB->where('StateName', $state['name'])->pluck('StatesId')->first();
                                $cityData[] = [
                                    'CityName' => $city['name'],
                                    'StateId' => $stateId,
                                ];
                                $updatedItems['Cities'][] = 'City Name:-' . $city['name'] . ' State Id:- ' . $stateId;
                            }
                        }
                    }
                }
            }
            if (isset($stateData)) {
                State::insert($stateData);
            }
            if (isset($cityData)) {
                Cities::insert($cityData);
            }
            Log::info($updatedItems);
            Log::info("The Country State City cron job was executed successfully on " . Carbon::now()->toDateTimeString());
            return true;
        } catch (Exception $e) {
            Log::info("The Country State City cron job was not executed successfully on " . Carbon::now()->toDateTimeString());
            Log::info($e->getMessage());
        }
    }
}
