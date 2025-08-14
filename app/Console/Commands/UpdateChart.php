<?php

namespace App\Console\Commands;

use Aithentic\Dashboard\Services\v8\Dashboard;
use App\Models\Clients\Client;
use App\Models\Clients\ClientRole;
use App\Models\User\UserClientLink;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class UpdateChart extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'updateChart';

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
        $dashboard = new Dashboard();
        Log::channel('queue_custom_channel')->info("UpdateCharts");
        // get keys that start with update chart
        $keys = Redis::keys('updateTechChart:*');
        //traverse all keys
        foreach($keys as $key) {
            $key = substr($key, strpos($key, ':')+2);
            Log::channel('queue_custom_channel')->info($key);
            // find all partners, as we want to update chart for me and my partners
            $clients = json_decode(Redis::get('updateTechChart: ' . $key));
            if(Redis::exists('updateTechChart: ' . $key)) {
                $client = Client::where('ClientId', $key)->first();
                if($client) {
                    $roleId = $client->RoleId;
                    // Redis::del('techGroupChart:' . $key);
                    Log::channel('queue_custom_channel')->info('here');
                    if($roleId == ClientRole::ENDUSER || $roleId == ClientRole::ADMIN)
                        $dashboard->requestAction('techGroup', ['clientId' => $key], true);
                    else
                        $dashboard->requestAction('techGroupPartners', ['clientRole' => $roleId, 'clientId' => $key], true);
                    // Log::channel('queue_custom_channel')->info('here');
                    // Redis::del('techTypeChart:' . $key);
                    $dashboard->requestAction('techTypes', ['clientRole' => $roleId, 'clientId' => $key], true);
                    // Redis::del('techAgingChart:' . $key);
                    $dashboard->requestAction('techAging', ['clientRole' => $roleId, 'clientId' => $key], true);
                    // Redis::del('techForecastChart:' . $key);
                    $dashboard->requestAction('techForecastSpend', ['clientId' => $key], true);
                    // Redis::del('techAutoRenewForecastChart:' . $key);
                    $dashboard->requestAction('techAutoRenewForecast', ['clientId' => $key], true);
                    Redis::del('updateTechChart: ' . $key);
                }
            }

            if($clients) {
                $clients = array_filter($clients, fn($q) => $q != null);
                foreach($clients as $client) {
                    $client = Client::where('ClientId', $client)->first();
                    if($client) {
                        $roleId = $client->RoleId;
                        // Redis::del('techGroupChart:' . $client);
                        Log::channel('queue_custom_channel')->info('here');
                        if($roleId == ClientRole::ENDUSER || $roleId == ClientRole::ADMIN)
                            $dashboard->requestAction('techGroup', ['clientId' => $client], true);
                        else
                            $dashboard->requestAction('techGroupPartners', ['clientRole' => $roleId, 'clientId' => $client], true);
                        // Log::channel('queue_custom_channel')->info('here');
                        // Redis::del('techTypeChart:' . $client);
                        $dashboard->requestAction('techTypes', ['clientRole' => $roleId, 'clientId' => $client], true);
                        // Redis::del('techAgingChart:' . $client);
                        $dashboard->requestAction('techAging', ['clientRole' => $roleId, 'clientId' => $client], true);
                        Redis::del('updateTechChart: ' . $client);
                    }
                }
            }
        }

        // find all clientId
        $keys = Redis::keys('updateSharedTechChart:*');
        foreach($keys as $key) {
            $key = substr($key, strpos($key, ':')+2);
            // get all related users to current index client
            $users = UserClientLink::where('ClientId', $key)->pluck('UserId')->toArray();
            foreach($users as $user) {
                // update every user data in redis
                Redis::del('sharedTechChart:' . $key . ',' . $user);
                $dashboard->requestAction('sharedTech', ['clientId' => $key, 'userId' => $user]);
            }
            //get all partners and traverse each of its users
            //upate data in redis
            $clients = json_decode(Redis::get('updateSharedTechChart: ' . $key));
            if($clients) {
                foreach($clients as $client) {
                    $users = UserClientLink::where('ClientId', $client)->pluck('UserId')->toArray();
                    foreach($users as $user) {
                        Redis::del('sharedTechChart:' . $client . ',' . $user);
                        $dashboard->requestAction('sharedTech', ['clientId' => $client, 'userId' => $user]);
                    }
                }
            }
            Redis::del('updateSharedTechChart: ' . $key);
        }
    }
}
