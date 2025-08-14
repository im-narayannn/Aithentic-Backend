<?php

namespace App\Console\Commands;

use App\Mail\ActivateSuspendAccountMail;
use App\Mail\UnreadAlertsEmail;
use App\Models\Alerts\Alert;
use App\Models\Clients\Client;
use App\Models\Company\Company;
use App\Models\Company\CompanyClientLink;
use App\Models\Request\SuspendRequest;
use App\Models\TimeZone;
use App\Models\Transaction\Subscription;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use Illuminate\Console\Command;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class CheckUserActivity extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:checkUserActivity';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = "Checks the user's last login and sends unread alerts by email if the user is inactive for more than 24 hours.";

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
        $mailContent = [];
        // Fetch all client IDs associated with active companies
        $clientIds = CompanyClientLink::whereIn('CompanyId', function ($query) {
            $query->select('CompanyId')
                ->from('Company')
                ->where('CompanyStatus', ACTIVE);
        })
            ->pluck('ClientId');
        // Fetch all users IDs associated with client ID
        $userIds = UserClientLink::join('User', 'User.UserId', '=', 'UserClientLink.UserId')
            ->whereIn('UserClientLink.ClientId', $clientIds)
            ->where('User.LastLogin', '<', Carbon::now()->subHours(24))
            ->distinct()
            ->select('User.UserId', 'User.Email', 'UserClientLink.ClientId', 'User.FirstName', 'User.LastName')
            ->get();
        foreach ($userIds as $value) {
            $roleId = Client::where('ClientId', $value->ClientId)->select('RoleId')->get()->toArray();
            $response = Alert::leftJoin('AlertSourceType as ast', 'ast.AlertSourceTypeId', '=', 'Alert.AlertSourceTypeId')
                ->where('Alert.ClientId', '=', $value->ClientId)
                ->where('Alert.UserId', '=', $value->UserId)
                ->where('Alert.IsRead', '=', '0')
                ->where('Alert.Status', '<>', 'Deleted')
                ->where('Alert.CreatedAt', '>', Carbon::now()->subHours(24))
                ->selectRaw('Alert.AlertId, Alert.UserId, Alert.AlertType, EntityId as EI, IsRead, Content, ast.SourceDef, Alert.CreatedAt')
                ->get()
                ->toArray();
            if (count($response) > 0) {
                foreach ($response as $val) {
                    $contentAndUrl = [];
                    $contentAndUrl['Content'] = $val['Content'];
                    $contentAndUrl['Url'] = '/notification/' . $value->Email . '/' . $roleId[0]['RoleId'] . '/' . $val['AlertType'];
                    array_push($mailContent, $contentAndUrl);
                    // $mailContent[] =  $val['CreatedAt'] . '/notification/2023-04-25 11:12:25' . $value->Email . '/' . $roleId[0]['RoleId'] . '/' . $val['AlertType'] . '/' . $val['SourceDef'] . '/' . $val['AlertId'] . '/' . $val['EI'];
                }
                Mail::send(new UnreadAlertsEmail($value->Email, $mailContent, ucfirst($value->FirstName).' '.ucfirst($value->LastName)));
            }
        }
    }
}
