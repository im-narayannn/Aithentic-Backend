<?php

namespace App\Console\Commands;

use App\Mail\ActivateSuspendAccountMail;
use App\Models\Company\CompanyClientLink;
use App\Models\Request\SuspendRequest;
use App\Models\TimeZone;
use App\Models\Transaction\Subscription;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use Illuminate\Console\Command;
use App\Models\User\UserRole;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class AccountSuspensionNotification extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'suspend:notification';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notify user to activate their suspend Account in timely interval';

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
        $logo = Storage::disk('s3')->url('Aithentic-Logo/logo.png');
        $suspendedAcc = SuspendRequest::where('Status', SuspendRequest::SUSPENDED)->get();

        foreach ($suspendedAcc as $suspended) {
            $subscriptionId = $suspended->SubscriptionId;
            $userRoles = [
                UserRole::ENDUSERSUBSCRIBER,
                UserRole::MANUSUBSCRIBER,
                UserRole::SUPPLIERSUBSCRIBER,
                UserRole::SUPPORTSUBSCRIBER
            ];
            $userAdmin = [
                UserRole::ADMIN,
                UserRole::MANUADMIN,
                UserRole::SUPPLIERADMIN,
                UserRole::SUPPORTADMIN
            ];
            $userId = Subscription::where("SubscriptionId", $subscriptionId)
            ->leftjoin('UserClientLink', 'UserClientLink.ClientId', '=', 'Subscription.ClientId')
            ->leftJoin('UserRoleLink', 'UserRoleLink.UserId', '=', 'UserClientLink.UserId')
            ->whereIn('UserRoleLink.RoleId', $userRoles)
            ->distinct()
            ->pluck('UserClientLink.UserId')->toArray();

            $emails = User::find($userId[0])->Email;
            $suspendEndDate = $suspended->SuspendRequestEndDate;
            $endDateSuspend = Carbon::createFromFormat('Y-m-d H:i:s', $suspendEndDate)->toDateString();

            $userIdd = User::find($userId[0]);
            $client = $userIdd->userClientLink->userClient;
            $companyId = CompanyClientLink::where('ClientId', $client->ClientId)->pluck('CompanyId');
            $allUserIds = UserClientLink::where("CompanyId", $companyId)->distinct()->pluck('UserId')->toArray();
            $currentDate = Carbon::parse(now())->toDateString();

            $adminEmail = User::leftJoin('UserRoleLink', 'UserRoleLink.UserId', '=', 'User.UserId')
            ->whereIn('UserRoleLink.UserId', $allUserIds)
            ->whereIn('UserRoleLink.RoleId', $userAdmin)
            ->pluck('User.Email')->toArray();

             array_push($adminEmail, $emails);

            //Difference in current date and End Date to send email notification for account Activation.
            $days = now()->startOfDay()->diffInDays($endDateSuspend, false);
            $today = $currentDate == $endDateSuspend;

            $enddate = getFromDateAttribute($endDateSuspend);

            if ($days == SuspendRequest::FIFTEENTH_DAY ||
                $days == SuspendRequest::SEVENTH_DAY ||
                $days == SuspendRequest::THIRD_DAY ||
                $today) {
                Mail::send(new ActivateSuspendAccountMail($enddate, $userId, $adminEmail, $logo));
            }

        }
    }
}
