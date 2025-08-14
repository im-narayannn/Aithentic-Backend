<?php

namespace App\Services\v1;

use App\Jobs\v1\AssetTriggerJob;
use JWTAuth;
use App\Models\User\User as UserModel;
use App\Models\Department;
use App\Models\RefreshToken;
use App\Models\Transaction\Plan;
use App\Models\Transaction\PlanSlot;
use App\Models\Transaction\Subscription;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redis;

class Authenticate
{
    /**
     * @var null
     */
    protected $token = null;

    /**
     * @var bool
     */
    protected $check = false;

    /**
     * @var null
     */
    protected $user = null;

    /**
     * @var object
     */
    protected $payment;
    protected $secretsService;
    protected $stripe;

    public function __construct() {
        $this->stripe = new \Stripe\StripeClient(config('app.STRIPE_SECRET')); //NOSONAR
    }

    public function check($request, $mobile = false)
	{
		$this->user = UserModel::where('Email', $request->Email);
        if ($this->user->first()) {
            if($this->user->first()->UserStatus == UserModel::DELETED) {
                return [
                        'token' => $this->token,
                        'status' => UserModel::DELETED
                    ];
            }
            $client = UserClientLink::where('UserId', $this->user->first()->UserId)->first()->userClient;
            if(!Redis::exists('techGroupChart:' . $client->ClientId)) {
                Redis::set('updateTechChart: ' . $client->ClientId, null);
                AssetTriggerJob::dispatch();
            }
            $userRole = UserRoleLink::where('UserId', $this->user->first()->UserId)->first();
            $subscription = Subscription::where('ClientId', $client->ClientId)->first();
            if($subscription && ($subscription->SubscriptionStatus === Subscription::INACTIVE
                || $subscription->SubscriptionStatus === Subscription::DELETED
                ) && (
                    $userRole->RoleId !== UserRole::MANUSUBSCRIBER &&
                    $userRole->RoleId !== UserRole::ENDUSERSUBSCRIBER &&
                    $userRole->RoleId !== UserRole::SUPPLIERSUBSCRIBER &&
                    $userRole->RoleId !== UserRole::SUPPORTSUBSCRIBER
                )) {
                    return [
                        'status' => $client->ClientStatus ?? '', 'subscriptionStatus' => $subscription->SubscriptionStatus
                    ];
            }
            $this->user->update(['LastLogin' => now()]);
            //del user from redis as it will get updated data from db in get-auth-user api and store in redis
            Redis::del('user:' . $this->user->first()->UserId);
            $this->user = $this->user->leftjoin('UserMetadata', 'User.UserId', '=', 'UserMetadata.UserId')->first();
            if ($this->user->UserStatus == UserModel::ACTIVE || $this->user->UserStatus == UserModel::SUSPEND) {

                //insert refresh token in RefreshToken Table
                // $insertRefreshToken = RefreshToken::insert([
                //     'UserId' =>$this->user->UserId,
                //     'Token' => $this->refreshToken,
                //     'Status' =>'Active',
                //     'DeviceId'=> $request->DeviceId
                // ]);

                return [
                    'userId' => $this->user->first()->UserId,
                    'emailEnabled' => $this->user->EnableEmail,
                    'phoneEnabled' => $this->user->EnableMobile,
                    'status' => ($client->ClientStatus == UserModel::CANCELLED) ?
                        UserModel::CANCELLED : UserModel::ACTIVE,
                    'subscriptionStatus' => Subscription::ACTIVE
                ];
            } else {
                return ['status' => $this->user->UserStatus ?? '', 'subscriptionStatus' => Subscription::ACTIVE];
            }
        }

        return ['status' => UserModel::INVALID_CREDENTIALS];
    }

    public function getUserInfo($mobile = false, $user = null)
    {
        $this->user = $mobile ? $user : \Auth::guard('api')->user();
        if (!$this->user) {
            throw new \Exception(__('message.unauthenticated'));
        }
        if (Redis::exists('user:' . $this->user->UserId)) {
            return Redis::get('user:' . $this->user->UserId);
        }
        try {
            Redis::set('userClientStatus:' . $this->user->UserId, $this->user->userClientLink->userClient->ClientStatus);
            Redis::set('user:' . $this->user->UserId, json_encode(collect($this->user)->merge($this->userDetails($this->user))), 'EX', 3600);
            return Redis::get('user:' . $this->user->UserId);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function userDetails($user)
    {
        if ($user) {
            $clientLink = $user->userClientLink;
            $clientId = $clientLink->ClientId;
            $clientRoleId = $clientLink->userClient->RoleId ?? "";
            $department = $location = null;

            if($user->department)
                $department = Department::where('DepartmentId', $user->department->DepartmentId)->first();

            $userCompany = $user->userClientLink->userCompany->companyAddressLink;
            $companyAddress = $userCompany->where('ClientIdAddedBy', $clientId)->where('AddressTypeId', 2)->first();
            $billingAddress = $userCompany->where('ClientIdAddedBy', $clientId)->where('AddressTypeId', 1)->first();
            $subscription = $clientLink->subscription;
            $plan = $subscription && $subscription->first()?
                Plan::find($subscription->PlanId):
                null;
            $planSlot = $subscription && $subscription->PlanSlotId ? $subscription->PlanSlotId : null;
            if ($subscription && $subscription->first() && $subscription->SubscriptionStripeId) {
                try {
                    $retrieveCard = (object)$this->retrieveCard($subscription);
                    if(!isset($retrieveCard->last4)) {
                        $planSlot = null; // keeping null so that user can buy new plan
                    } else {
                        $planType = $plan ? $plan->PlanTypeId : null;
                        if($planType != COMMERCIAL) {
                            $subscriptionItem = $this->stripe->subscriptionItems->retrieve($subscription->SlotSubscriptionItemStripeId, []);
                            $planSlot = PlanSlot::find($subscription->PlanSlotId);
                            if(isset($subscriptionItem->price) && (($subscription->BillingType === Plan::MONTH && $subscriptionItem->price->id !== $planSlot->MonthPriceId) || ($subscription->BillingType === Plan::YEAR && $subscriptionItem->price->id !== $planSlot->YearPriceId))) {
                                $planSlot = null; // keeping null so that user can buy new plan
                            } else {
                                $planSlot = $planSlot->PlanSlotId;
                            }
                        } else {
                            $planSlot = null; // keeping null so that user can buy new plan
                        }
                    }
                } catch (\Exception $e) {
                    \Log::channel('stripe')->error('Inside userDetailsMethod');
                    \Log::channel('stripe')->error($e->getMessage());
                    $planSlot = null; // keeping null so that user can buy new plan
                }
            }
            $roleId = $user->role->RoleId;

            if ($roleId && $clientRoleId) {
                // $permissions = \DB::table('Function  as fn')
                //  ->select('fn.FunctionName as PermissionName', 'fn.ApplicationArea', 'rp.Access')
                //  ->join('RolePermission as rp', 'rp.FunctionId', '=', 'fn.FunctionId')
                //  ->where('rp.UserRoleId', $roleId)
                //  ->get();

                $permissions = \DB::table('v_acl_dashboard_2')
                    ->where(['ClientRoleId' => $clientRoleId, 'UserRoleId' => $roleId])
                    ->join('ModulePermission as mP', 'mP.ModulePermissionId', '=', 'v_acl_dashboard_2.ModulePermissionId')
                    ->select(\DB::raw("m.ApplicationArea,m.ModuleName,  TRIM(BOTH '\r' FROM TRIM(BOTH '\n' FROM mP.PermissionName)) as PermissionName,v_acl_dashboard_2.Access,v_acl_dashboard_2.AccessId,mP.PermissionStatus"))
                    ->join('Module as m', 'm.ModuleId', '=', 'mP.ModuleId')->get()->groupBy('ModuleName');
            }

            $profilePic = UserClientLink::where('ClientId', $user->userClientLink->ClientId)->first()->user->ProfilePic;
            $res = collect(
                [
                    'CompanyName' => $user->userClientLink->userCompany->CompanyName,
                    'CompanyId' => $user->userClientLink->CompanyId,
                    'CompanyAddress' => $companyAddress ? $companyAddress->companyAddress : null,
                    'BillingAddress' => $billingAddress ? $billingAddress->companyAddress : null,
                    'RoleId' => $user->userClientLink->userClient->RoleId ?? '',
                    'ProfileComplete' => $user->userClientLink->userClient->ProfileComplete,
                    'TempDashboard' => is_null($user->userClientLink->userClient->AssetIdConfig) ? true : false,
                    'cardType' => isset($retrieveCard) && isset($retrieveCard->last4) ? $retrieveCard->brand : null,
                    'Location' => $location ? $location->Name : ($user->location ?  $user->location->Name : null),
                    'Department' => $department ? $department->DepartmentName : ($user->department ?  $user->department->DepartmentName : null),
                    'DepartmentId' => $user->department ? $user->department->DepartmentId : null,
                    'PartnersCount' => $user->userClientLink->userClient->partnersCount->count(),
                    'SubscriptionStatus' => $subscription && !$subscription->PlanSlotId && $subscription->SubscriptionStatus === Subscription::DELETED ? null : ($subscription && $subscription->PlanSlotId ? $subscription->SubscriptionStatus : ($subscription && $subscription->PlanId && Plan::find($subscription->PlanId)->PlanTypeId != 1 ? $subscription->SubscriptionStatus: null)),
                    'ProfilePic' => $profilePic != null ? \Storage::url('images/' . $profilePic) : null,
                    'assets' => $subscription->MaxAssets ?? '',
                    'planType' => $subscription->BillingType ?? '',
                    'PlanSlot' => $planSlot,
                    'IsStripeEnabled' => $plan ? $plan->IsStripeEnabled : null,
                    'PlanId' => $planSlot ? PlanSlot::find($planSlot)->PlanId : null,
                    'PlanTypeId' => $subscription && $subscription->PlanId ? Plan::find($subscription->PlanId)->PlanTypeId : null,
                    'CancelAtPeriodEnd' => $subscription && $subscription->BillingType != 'Basic Free' ? $this->retrieveSubs($subscription)->cancel_at_period_end : '',
                    'expiryofplan' => $subscription ? Carbon::parse($subscription->PlanEndDate)->toDateString() : '',
                    'billingcost' => $subscription->Price ?? '',
                    'lastForDigitofCard' => isset($retrieveCard) && isset($retrieveCard->last4) ? $retrieveCard->last4 . ' ' . '[' . $retrieveCard->exp_month . '/' . $retrieveCard->exp_year . ']' : '',
                    'UserRole' => $user->role ? $user->role->userRole : '',
                    'ClientId' => $clientId,
                    'HardwareRenewalYears' => $user->userClientLink->userClient->HardwareProductLifeYears,
                    'Permissions' => $permissions ?? '',
                    // Added Location type name also in get-auth-user api
                    'LocationTypeName' => $user->location ? $user->location->LocationTypeName : ''
                ]
            );
            Redis::expire('user:' . $user->userId, 3600);
            return $res;
        }
    }

    public function retrieveSubs($subs)
    {
        try {
            return $this->stripe->subscriptions->retrieve(
                $subs->SubscriptionStripeId,
                []
            );
        } catch (\Exception $e) {
            \Log::channel('stripe')->error('Inside retrieveSubs');
            \Log::channel('stripe')->error($e->getMessage());
            $data = new \stdClass;
            $data->cancel_at_period_end = '';
            return $data;
        }
    }

    public function retrieveCard($subscription)
    {
        try {
            $retrievecustomer = $this->stripe->customers->retrieve(
                $subscription->CustomerStripeId,
                []
            );

            // this is old users, new users will not have payment methods, they will have source
            if($retrievecustomer->invoice_settings->default_payment_method) {
                $paymentMethods = $this->stripe->customers->allPaymentMethods(
                    $subscription->CustomerStripeId,
                    [
                        'type' => 'card',
                        'limit' => 20
                    ],
                );
                foreach($paymentMethods['data'] as $paymentMethod) {
                    $this->stripe->paymentMethods->detach(
                        $paymentMethod['id'],
                        []
                    );
                }
            }

            if(!$retrievecustomer->default_source) {
                // create a default source for old users
                // this will be executed only for old users, new users will not have this
                $source = $this->stripe->customers->createSource(
                    $subscription->CustomerStripeId,
                    ['source' => createToken()]
                );
            }

            $source = $this->stripe->customers->retrieveSource(
                $subscription->CustomerStripeId,
                $retrievecustomer->default_source,
                []
            );

            return $source;
        } catch (\Exception $e) {
            \Log::channel('stripe')->error('Inside retrieveCard');
            \Log::channel('stripe')->error($e->getMessage());
            $data = new \stdClass;
            return $data;
        }
    }
}
