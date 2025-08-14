<?php

namespace App\Console\Commands;

use App\Jobs\v8\AccountCancellationRequest;
use App\Jobs\v8\DeleteSubscriptionConnector;
use App\Models\Clients\Client;
use App\Models\Request\SuspendRequest;
use App\Models\Transaction\Subscription;
use App\Models\Transaction\SubscriptionLog;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SuspendAccount extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:suspendAccount';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'suspend account of a client';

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
            $subscriptionId = SuspendRequest::where('Status', SuspendRequest::SUSPEND_REQUESTED)
                                                ->whereDate('SuspendRequestStartDate', Carbon::now('UTC')->toDateString())
                                                ->pluck('SubscriptionId')->toArray();
            SuspendRequest::whereIn('SubscriptionId', $subscriptionId)->update(['Status' => SuspendRequest::SUSPENDED]);
            $clients = Subscription::join('SuspendSubscriptionRequest as sr', 'sr.SubscriptionId', '=', 'Subscription.SubscriptionId')
                                        ->whereIn('sr.SubscriptionId', $subscriptionId)
                                        ->select('SubscriptionStripeId', 'ClientId', 'SuspendRequestStartDate', 'SuspendRequestEndDate')
                                        ->get();
            foreach($clients as $client) {
                cancelSubscription($client->SubscriptionStripeId);
                cancelPendingContracts($client->ClientId, $client->SuspendRequestStartDate, $client->SuspendRequestEndDate);
                Client::where('ClientId', $client->ClientId)->update(['ClientStatus' => Client::SUSPENDED]);
                DeleteSubscriptionConnector::dispatch(auth('api')->user()->userClientLink->ClientId);
                $subscription = array_filter(Subscription::where('ClientId', $client->ClientId)->first()->toArray(), fn($q) => $q != 'CompanyAddressId', ARRAY_FILTER_USE_KEY);
                SubscriptionLog::create($subscription);
            }
            // Alert notification for super admin
            foreach($subscriptionId as $val){
                $suspendRequestId = SuspendRequest::where('SubscriptionId', $val)->where('Status', SuspendRequest::SUSPEND)->first();
                AccountCancellationRequest::dispatch(SUSPEND_REQUEST, ADMIN_CLIENT_ID, auth('api')->user(), SUSPENDED_ALERT_ID, $suspendRequestId->SuspendSubscriptionRequestId, '', Carbon::createFromFormat(DATE_FORMAT_DB, $suspendRequestId->SuspendRequestEndDate)->format(DATE_FORMAT_UI_US));
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
