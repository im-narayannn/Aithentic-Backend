<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Clients\Client;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Models\Transaction\Subscription;
use App\Services\v8\Authenticate;
use App\Models\User\UserRoleLink;
use App\Jobs\v8\CreditCardExpires;
use App\Models\Alerts\Alert;

class CreditCardExpire extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'CreditCardExpire';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Credit expire soon';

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
     * @SuppressWarnings("php:S3776")
     */
    public function handle()
    {
        $clients = Client::pluck('ClientId')->toArray();
        $subscribtionIds = Subscription::whereIn('ClientId', $clients)
            ->whereNotNull('SubscriptionStripeId')
            ->whereNotNull('CustomerStripeId')
            ->select('SubscriptionStripeId', 'ClientId', 'SubscriptionId', 'CustomerStripeId')
            ->where('SubscriptionStatus', ACTIVE)
            ->where('StripeStatus', 'active')->get();
        $oneMonth = DB::table('AlertTemplate')->where('AlertTemplateId', Alert::ONE_MONTH)->first();
        $twoMonth = DB::table('AlertTemplate')->where('AlertTemplateId', Alert::TWO_MONTH)->first();

        foreach ($subscribtionIds as $subscribtionId) {
            $creditService = new Authenticate;
            $stripeData = $creditService->retrieveCard($subscribtionId);
            if (isset($stripeData->object) && $stripeData->object == 'card') {
                $userDate = new \DateTime($stripeData->exp_year . '-' . $stripeData->exp_month . '-01');
                $currentDate = new \DateTime();
                $diff =  $userDate->diff($currentDate);
                $months = $diff->y * 12 + $diff->m + $diff->d / 30;
                $month = (int) round($months);
                if ($month == 2 || $month == 1) {
                    $users = DB::table('UserClientLink')->where('ClientId', $subscribtionId->ClientId)->pluck('UserId')->toArray();
                    $user = UserRoleLink::whereIn('UserId', $users)
                        ->with('admin')
                        ->whereHas('admin', function ($q) {
                            $q->where('RoleId', 4);
                        })->first();
                    if (isset($user) || !empty($user)) {
                        CreditCardExpires::dispatch($user->admin->Email, $stripeData->last4, $month);
                    }
                    $cardNumber = "XXXX" . $stripeData->last4;
                    Alert::firstOrCreate([
                        'UserId' => $user->UserId,
                        'ClientId' => $subscribtionId->ClientId,
                        'EntityId' => $subscribtionId->SubscriptionId
                    ], [
                        'AlertSourceTypeId' => $month == 2 ? $twoMonth->AlertSourceTypeId : $oneMonth->AlertSourceTypeId,
                        'IsRead' => 0,
                        'Content' => $month == 2 ? str_replace('<Number>', $cardNumber, $twoMonth->TemplateDesc) : str_replace('<Number>', $cardNumber, $oneMonth->TemplateDesc),
                        'AlertType' => 'Response',
                        'CreatedAt' => Carbon::now('UTC'),
                        'UpdatedAt' => Carbon::now('UTC')
                    ]);
                }
            }
        }
    }
}
