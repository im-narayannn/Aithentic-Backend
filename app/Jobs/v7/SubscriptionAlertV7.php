<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Mail\Subscription;
use App\Models\Alerts\Alert;
use App\Models\Transaction\Plan;
use App\Models\Transaction\Subscription as TransactionSubscription;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SubscriptionAlertV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $clientId;
    protected $type;
    protected $subscriptionId;
    protected $billingType;
    protected $userId;
    protected $maxAssets;
    protected $planName;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($clientId, $type, $subscriptionId, $billingType, $userId, $maxAssets, $planName)
    {
        $this->clientId = $clientId;
        $this->type = $type;
        $this->subscriptionId = $subscriptionId;
        $this->billingType = $billingType;
        $this->userId = $userId;
        $this->maxAssets = $maxAssets;
        $this->planName = $planName;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $userIds = UserClientLink::join('UserRoleLink as url', 'url.UserId', '=', 'UserClientLink.UserId')
                ->where('ClientId', $this->clientId)
                ->whereIn('url.RoleId', [
                    UserRole::SUPPLIERADMIN,
                    UserRole::SUPPLIERSUBSCRIBER,
                    UserRole::SUPPORTADMIN,
                    UserRole::SUPPORTSUBSCRIBER,
                    UserRole::MANUADMIN,
                    UserRole::MANUSUBSCRIBER,
                    UserRole::ENDUSERSUBSCRIBER,
                    UserRole::ADMIN
                ])
                ->pluck('url.UserId')->toArray();
			$userEmails = User::whereIn('UserId', $userIds)
                        ->where('UserStatus', ACTIVE)
                        ->pluck('Email', 'UserId')->toArray();
			if($this->type == 'Create') {
				$alertSourceTypeId = Alert::SUBS_CREATED;
			} else {
				$alertSourceTypeId = Alert::SUBS_UPDATED;
				// Alert::where('EntityId', $this->subscriptionId)->update(['Status' => 'Deleted']);
			}
			$template = DB::table('AlertTemplate')->where('AlertTemplateId', $alertSourceTypeId)->first()->TemplateDesc;
			$planType = Plan::find(TransactionSubscription::find($this->subscriptionId)->PlanId)->PlanTypeId;
            $emails = [];
			foreach($userIds as $userId) {
                array_push($emails, $userEmails[$userId]);
                $isAlertPerimssion = checkAlertsPermission($userId, SYSTEM_ALERTS);
                if($isAlertPerimssion) {
                    $alert = [
                        'UserId' => $userId,
                        'ClientId' => $this->clientId,
                        'AlertSourceTypeId' => $alertSourceTypeId,
                        'AlertType' => 'System',
                        'EntityId' => $this->subscriptionId,
                        'Content' => str_replace('<Plan>', $planType == COMMERCIAL ? 'Subscription' : $this->billingType, $template),
                        'CreatedAt' => Carbon::now('UTC'),
                        'UpdatedAt' => Carbon::now('UTC')
                    ];
                    $alertObj = Alert::create($alert);
                    $alertObj = Alert::with('source')->where('AlertId', $alertObj->AlertId)->selectRaw('AlertId, EntityId as EI, EntityId, Content, AlertSourceTypeId, CreatedAt, ClientId, UserId, IsRead, AlertType')->first()->toArray();
                    ExportFiles::dispatch(SUBSCRIPTION_ALERT, (object)['EntityId' => $this->subscriptionId], $this->userId, ALERT, $userId, $alertObj);
                }
			}
			Mail::send(new Subscription($emails, $this->planName, $this->type, $this->maxAssets));
    }

    public function failed() {

    }
}
