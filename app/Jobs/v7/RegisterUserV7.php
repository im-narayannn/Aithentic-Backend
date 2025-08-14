<?php

namespace App\Jobs\v7;

use App\Models\{
    Clients\Client,
    Company\Company,
    Company\CompanyClientLink,
    Partner,
    User\User,
    User\UserClientLink,
    User\UserInviteEmail,
    User\UserRole,
    User\UserRoleLink
};
use App\Models\Clients\ClientAlertConfig;
use App\Models\Clients\ClientRole;
use App\Models\Company\CompanyDomain;
use App\Models\Transaction\Subscription;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RegisterUserV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $request;
    protected $user;
    protected $token;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($request, $user, $token)
    {
        $this->request = $request;
        $this->user = $user;
        $this->token = $token;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            DB::beginTransaction();
            $user = $this->user;
            $token = $this->token;
            if ($user) {
               
                $company = Company::where('CompanyName', $this->request['CompanyName'])->first();
                if ($this->request['Type'] != 'Update' && !$company) {
                    $client = Client::create(['RoleId' => $this->request['RoleId'], 'ProfileComplete' => Client::INCOMPLETE , 'ClientStatus'=> User::INACTIVE]);
                
                    $company = Company::create(['CompanyName' => $this->request['CompanyName'], 'ClientId' => $client->ClientId, 'CompanyStatus' => Company::ACTIVE]);
                } elseif ($this->request['Type'] === 'Contract' && $company) {
                    $client = Client::create(['RoleId' => $this->request['RoleId'], 'ProfileComplete' => Client::INCOMPLETE]);
                } elseif ($this->request['Type'] == 'Update') {
                    $client = UserClientLink::join('Client as c', 'c.ClientId', '=', 'UserClientLink.ClientId')
                                                ->where(['UserId' => $this->request['UserId'], 'RoleId' => $this->request['OldRoleId']])
                                                ->first();
                    $company = CompanyClientLink::where('ClientId', $client->ClientId)->first();
                    Company::where('CompanyId', $company->CompanyId)->update(['CompanyName' => $this->request['CompanyName']]);
                    Client::where(['ClientId' => $client->ClientId])->update(['RoleId' => $this->request['RoleId']]);
                } else {
                    $client = CompanyClientLink::join('Client as c', 'c.ClientId', '=', 'CompanyClientLink.ClientId')
                                                    ->where(['CompanyId' => $company->CompanyId, 'RoleId' => $this->request['RoleId']])
                                                    ->first();

                    if (!$client) {
                        $client = Client::create(['RoleId' => $this->request['RoleId'], 'ProfileComplete' => Client::INCOMPLETE , 'ClientStatus'=> User::INACTIVE ]);

                        if (!$company)
                            $company = Company::create(['CompanyName' => $this->request['CompanyName'], 'ClientId' => $client->ClientId, 'CompanyStatus' => Company::ACTIVE]);
                    }
                }

                if ($company) {
                    $companyClientLink = CompanyClientLink::where(['CompanyId' => $company->CompanyId, 'ClientId' => $client->ClientId])->first();
                    if (!$companyClientLink) {
                        CompanyClientLink::create(['CompanyId' => $company->CompanyId, 'ClientId' => $client->ClientId]);
                    }
                    
                    //create domain from user email
                    CompanyDomain::updateOrCreate([
                            'CompanyId' => $company->CompanyId,
                            'CompanyDomainName' => substr(
                                $this->request['Email'],
                                strpos($this->request['Email'], '@') + 1
                            )
                            
                        ],
                        [
                            'ClientIdAddedBy' => $client->ClientId
                        ]
                    );
                    $ucl = UserClientLink::where(['UserId' => $user->UserId, 'CompanyId' => $company->CompanyId]);
                    if ($ucl->first()) {
                        // this happen due to cancelled reactivated or changed params after registering
                        $ucl->update(['ClientId' => $client->ClientId, 'DeletedAt' => null]);
                        Client::where('ClientId', $client->ClientId)->update(['ProfileComplete' => Client::INCOMPLETE]);
                        if ($client->ClientStatus === Client::CANCELLED)
                            Subscription::where('ClientId', $client->ClientId)->update(['PlanSlotId' => null, 'SubscriptionStripeId' => null, 'SlotSubscriptionItemStripeId' => null]);
                    } else {
                        UserClientLink::create(['UserId' => $user->UserId, 'ClientId' => $client->ClientId, 'CompanyId' => $company->CompanyId]);
                    }
                    // User::join('UserClientLink as ucl' ,'ucl.UserId' , 'User.UserId')
                    // ->join('Client as c' , 'c.ClientId' , 'ucl.ClientId')
                    // ->where('User.UserId' , $user->UserId)
                    // ->where('User.Password' , null)
                    // ->update([
                    //     'c.ClientStatus' => User::INACTIVE
                    // ]);
                    Company::where('CompanyName', $company->CompanyName)->update(['CompanyStatus' => 1]);
                    //update linkid so that each user's department can be identified
                    //update employeeid as combination of (clientid + userid)
                    switch($this->request['RoleId']) {
                        case ClientRole::ENDUSER: $userRole = UserRole::ENDUSERSUBSCRIBER;
                        break;
                        case ClientRole::MANUFACTURER: $userRole = UserRole::MANUSUBSCRIBER;
                        break;
                        case ClientRole::SUPPLIER: $userRole = UserRole::SUPPLIERSUBSCRIBER;
                        break;
                        case ClientRole::SUPPORTPARTNER: $userRole = UserRole::SUPPORTSUBSCRIBER;
                        break;
                    }
                    User::where('UserId', $user->UserId)->update(['EmployeeId' => $client->ClientId . "" . $user->UserId]);
                    $url = UserRoleLink::where(['UserId' => $user->UserId]);
                    if ($url->first()) {
                        $url->update(['RoleId' => $userRole]);
                    } else {
                        UserRoleLink::create(['UserId' => $user->UserId, 'RoleId' => $userRole]);
                    }
                    //default alert setting
                    ClientAlertConfig::updateOrCreate(
                        [
                            'ClientId' => $client->ClientId
                        ],
                        [
                            'DaysContractEnd' => '30',
                            'DaysAlertAuditInterval' => '365',
                            'DaysAlertAuditWarning' => '14',
                            'DaysChangeNotification' => '30',
                            'EmailPingAlert' => 1
                        ]
                    );
                }

                // if ($this->request['Type'] == 'Partner' || $this->request['Type'] == 'Contract') {

                //     $partner = CompanyContact::where('ContactEmail', $user->Email)->first();
                //     if ($partner) {
                //         User::where('Email', $user->Email)->update(['UserType' => User::Partner]);
                //     }
                // }

                $arr = ['Email' => $this->request['Email'], 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => UserInviteEmail::DEFAULT_COMPANY_ROLE];
                if ($this->request['Type'] == 'Contract') {
                    $arr['ContractId'] = $this->request['ContractId'];
                }
                $userInvite = UserInviteEmail::where(['Email' => $this->request['Email'], 'Token' => $this->request['Token']])->update(['Status' => UserInviteEmail::DELETED]);
                $userInvite = UserInviteEmail::insert($arr);

                if ($userInvite) {
                    DB::commit();
                    // SystemAlert::dispatch($client->ClientId, $user->UserId, 'Setup'); // Change flow of alert message
                    RegisterMailJobV7::dispatch($this->request, $token, $this->request['Type']);
                }
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::channel('queue_custom_channel')->info($e->getMessage());
        }
    }
}
