<?php

namespace App\Console\Commands;

use App\Models\Currency;
use Illuminate\Console\Command;
use Symfony\Component\HttpFoundation\Response;

class UpdateCurrency extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'updateCurrency';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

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
        $endpoint = "https://freecurrencyapi.net/api/v2/latest";
        $client = new \GuzzleHttp\Client();

        $response = $client->request('GET', $endpoint, ['query' => [
            'apikey' => config('app.currency_key')
        ]]);

        $statusCode = $response->getStatusCode();
        $content = json_decode($response->getBody(), true);
        $currencies = Currency::get();
        if($statusCode == Response::HTTP_OK) {
            foreach($currencies as $currency) {
                if($content['query']['base_currency'] == $currency->CurrencyCode)
                    Currency::where('CurrencyCode', $currency->CurrencyCode)->update(['CurrencyValue' => 1.00]);
                else
                    Currency::where('CurrencyCode', $currency->CurrencyCode)->update(['CurrencyValue' => $content['data'][$currency->CurrencyCode]]);
            }
        }
    }
}
