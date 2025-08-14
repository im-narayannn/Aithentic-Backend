<?php

namespace App\Console\Commands;

use App\Jobs\v8\AccountCancellationRequest;
use App\Models\Clients\Client;
use App\Models\Request\SuspendRequest;
use App\Models\TimeZone;
use App\Models\Transaction\Subscription;
use App\Models\User\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RestoreAccount extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:restoreAccount';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Restore account of a client';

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
            $subscriptionId = SuspendRequest::where('Status', SuspendRequest::SUSPENDED)
                                                ->pluck('SubscriptionId')
                                                ->toArray();
            $clients = Subscription::whereIn('SubscriptionId', $subscriptionId)
                        ->whereNotNull('SubscriptionStripeId')
                        ->whereNotNull('CustomerStripeId')->get();
            foreach($clients as $client) {
                $subscription = SuspendRequest::where('SubscriptionId', $client->SubscriptionId)->where('Status', SuspendRequest::SUSPENDED)->first();
                $isSuspensionEnded = now()->startOfDay()->gte(
                    Carbon::parse($subscription->SuspendRequestEndDate)->startOfDay()
                );
                if($isSuspensionEnded) {
                    if($client->BillingType !== Subscription::FREE_TYPE) {
                        $subscription = purchaseSubscription($client);
                        Subscription::where('SubscriptionId', $client->SubscriptionId)->update(['SubscriptionStripeId' => $subscription->id]);
                    }
                    SuspendRequest::where('SubscriptionId', $client->SubscriptionId)->update(['Status' => SuspendRequest::SUSPEND_REACTIVATED]);
                    Client::where('ClientId', $client->ClientId)->update(['ClientStatus' => Client::ACTIVE]);
                    $suspendRequestId = SuspendRequest::where('SubscriptionId', $client->SubscriptionId)->where('Status', SuspendRequest::SUSPEND_REACTIVATED)->first();
                    $userId = DB::table('UserClientLink as ucl')
                        ->join('User as u', 'ucl.UserId', 'u.UserId')
                        ->where('ucl.ClientId', $client->ClientId)
                        ->select('u.UserId')
                        ->first();
                    $user = User::find($userId->UserId);
                    AccountCancellationRequest::dispatch(SUSPEND_REQUEST, ADMIN_CLIENT_ID, $user, UNSUSPEND_ALERT_ID, $suspendRequestId->SuspendSubscriptionRequestId);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
