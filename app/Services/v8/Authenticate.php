<?php

namespace App\Services\v8;

use App\Jobs\v8\AssetTriggerJob;
use App\Models\User\User as UserModel;
use App\Models\Department;
use App\Models\Transaction\Plan;
use App\Models\Transaction\PlanSlot;
use App\Models\Transaction\Subscription;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Services\v8\SubscriptionConnectors;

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
     * @var object
     */
    protected $user = null;

    /**
     * @var object
     */
    protected $payment;

    protected $stripe;

     /**
     * @var \App\Services\v8\SubscriptionConnectors
     */
    protected $subscriptionConnectors;

    public function __construct() {
        $this->stripe = new \Stripe\StripeClient(config('app.STRIPE_SECRET'));
        $this->subscriptionConnectors = new SubscriptionConnectors;
    }

    /**
     * @SuppressWarnings("php:S1142")
     */
    public function check($request) {
        try {
            $this->user = UserModel::where('Email', $request->Email);

            if ($this->user->first()) {
                if ($this->user->first()->UserStatus == UserModel::DELETED) {
                    return [
                        'token' => $this->token,
                        'status' => UserModel::DELETED
                    ];
                }

                $client = UserClientLink::where('UserId', $this->user->first()->UserId)
                    ->first()->userClient;

                if (!Redis::exists('techGroupChart:' . $client->ClientId)) {
                    Redis::set('updateTechChart: ' . $client->ClientId, null);
                    AssetTriggerJob::dispatch();
                }

                $userRole = UserRoleLink::where('UserId', $this->user->first()->UserId)
                    ->first();
                $subscription = Subscription::where('ClientId', $client->ClientId)
                    ->first();

                if ($this->isSubscriptionInvalid($subscription, $userRole)) {
                    return [
                        'status' => $client->ClientStatus ?? '',
                        'subscriptionStatus' => $subscription->SubscriptionStatus
                    ];
                }

                $this->user->update(['LastLogin' => now()]);

                // Delete user from redis as it will get updated data from db in get-auth-user api and store in redis
                Redis::del('userClientStatus:' . $this->user->first()->UserId);
                Redis::del('user:' . $this->user->first()->UserId);

                $this->user = $this->user
                    ->leftjoin('UserMetadata', 'User.UserId', '=', 'UserMetadata.UserId')
                    ->first();

                if ($this->user->UserStatus == UserModel::ACTIVE ||
                    $this->user->UserStatus == UserModel::SUSPEND) {

                    return [
                        'userId' => $this->user->first()->UserId,
                        'emailEnabled' => $this->user->EnableEmail,
                        'phoneEnabled' => $this->user->EnableMobile,
                        'enableMFA' => $this->user->EnableMFA,
                        'status' => ($client->ClientStatus == UserModel::CANCELLED) ?
                            UserModel::CANCELLED : UserModel::ACTIVE,
                        'subscriptionStatus' => Subscription::ACTIVE
                    ];
                } else {
                    return [
                        'status' => $this->user->UserStatus ?? '',
                        'subscriptionStatus' => Subscription::ACTIVE
                    ];
                }
            }

            return ['status' => UserModel::INVALID_CREDENTIALS];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * function to check subscription is valid or not
     * @SuppressWarnings("php:S1067")
     */
    private function isSubscriptionInvalid($subscription, $userRole) {
        try {
            return $subscription && ($subscription->SubscriptionStatus === Subscription::INACTIVE
            || $subscription->SubscriptionStatus === Subscription::DELETED
            ) && (
                $userRole->RoleId !== UserRole::MANUSUBSCRIBER &&
                $userRole->RoleId !== UserRole::ENDUSERSUBSCRIBER &&
                $userRole->RoleId !== UserRole::SUPPLIERSUBSCRIBER &&
                $userRole->RoleId !== UserRole::SUPPORTSUBSCRIBER
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //this will be deprecated
    public function getUserInfo($mobile = false, $user = null) {
        $this->user = $mobile ? $user : Auth::guard('api')->user();
        if (!$this->user) {
            throw new \Exception(__('message.unauthenticated')); //NOSONAR
        }
        Redis::set('userClientStatus:' . $this->user->UserId, $this->user->userClientLink->userClient->ClientStatus);
        if (Redis::exists('user:' . $this->user->UserId)) {
            Log::info('User found in redis');
            return Redis::get('user:' . $this->user->UserId);
        }
        try {
            Log::info('User not found in redis');
            Redis::set('user:' . $this->user->UserId, json_encode(collect($this->user)->merge($this->userDetails($this->user))), 'EX', 3600);
            return Redis::get('user:' . $this->user->UserId);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //not cached anything
    //we do not know what need to be cached
    public function user() {
        try {
            $this->user = auth('api')->user();
            if (!$this->user) {
                throw new \Exception(__('message.unauthenticated')); //NOSONAR
            }
            return $this->user;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function company() {
        try {
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            $clientId = $userClientLink->ClientId;
            $userCompany = $userClientLink->userCompany;
            if (!$user) {
                throw new \Exception(__('message.unauthenticated')); //NOSONAR
            } else {
                $userCompanyAddress = $userCompany->companyAddressLink;
                $companyAddress = $userCompanyAddress->where('ClientIdAddedBy', $clientId)->where('AddressTypeId', 2)->first();
                $billingAddress = $userCompanyAddress->where('ClientIdAddedBy', $clientId)->where('AddressTypeId', 1)->first();
            }
            return [
                'CompanyAddress' => $companyAddress,
                'BillingAddress' => $billingAddress,
                'CompanyName' => $userCompany->CompanyName,
                'CompanyId' => $userClientLink->CompanyId
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function subscription() {
        try {
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            if (!$user) {
                throw new \Exception(__('message.unauthenticated')); //NOSONAR
            } else {
                $subscription = $userClientLink->subscription;
                $planAndPlanSlot = $this->planAndPlanSlot($subscription);
                $planSlot = $planAndPlanSlot[1];
                $plan = $planAndPlanSlot[0];
                $retrieveCard = $planAndPlanSlot[2];
            }
            return [
                'SubscriptionId' => $subscription->SubscriptionId,
                'Assets' => $subscription->MaxAssets ?? '',
                'PlanType' => $subscription->BillingType ?? '',
                'PlanSlot' => isset($planSlot) ? $planSlot->PlanSlotId : null,
                'IsStripeEnabled' => $plan ? $plan->IsStripeEnabled : null,
                'PlanId' => $planSlot ? $plan->PlanId : null,
                'PlanTypeId' => $subscription && $subscription->PlanId ? Plan::find($subscription->PlanId)->PlanTypeId : null,
                'CancelAtPeriodEnd' => $subscription && $subscription->BillingType != 'Basic Free' ? $this->retrieveSubs($subscription)->cancel_at_period_end : '',
                'Expiryofplan' => $subscription ? Carbon::parse($subscription->PlanEndDate)->toDateString() : '',
                'BillingCost' => $subscription->Price ?? '',
                'CardType' => isset($retrieveCard->last4) ? $retrieveCard->brand : null,
                'LastFourDigitofCard' => isset($retrieveCard->last4) ? $retrieveCard->last4 . ' ' . '[' . $retrieveCard->exp_month . '/' . $retrieveCard->exp_year . ']' : '',
                'SubscriptionStatus' => $this->subscriptionStatus($subscription)
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function planAndPlanSlot($subscription) {
        try {
            $plan = $subscription && $subscription->first() ?
                        Plan::find($subscription->PlanId)
                        :null;
            $planSlot = $subscription && $subscription->PlanSlotId ? $subscription->PlanSlotId : null;
            if ($subscription && $subscription->first() && $subscription->SubscriptionStripeId) {
                try {
                    $retrieveCard = (object)$this->retrieveCard($subscription);
                    $planSlot = $this->checkPlan($retrieveCard, $plan, $subscription);
                } catch (\Exception $e) {
                    Log::channel('stripe')->error('Inside userDetailsMethod');
                    Log::channel('stripe')->error($e->getMessage());
                    $planSlot = null; // keeping null so that user can buy new plan
                }
            }
            return [$plan, $planSlot, $retrieveCard];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function checkPlan($retrieveCard, $plan, $subscription) {
        try {
            $ps = null;
            if (!isset($retrieveCard->last4)) {
                $ps = null; // keeping null so that user can buy new plan
            } else {
                $planType = $plan ? $plan->PlanTypeId : null;
                if ($planType != COMMERCIAL) {
                    $ps = PlanSlot::find($subscription->PlanSlotId);
                } else {
                    $ps = null; // keeping null so that user can buy new plan
                }
            }
            return $ps;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function subscriptionStatus($subscription) {
        try {
            if($subscription && !$subscription->PlanSlotId && $subscription->SubscriptionStatus === Subscription::DELETED) {
                return null;
            } else {
                if($subscription && $subscription->PlanSlotId) {
                    return $subscription->SubscriptionStatus;
                } else {
                    return $this->checkSubscriptionPlan($subscription);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function checkSubscriptionPlan($subscription) {
        try {
            if($subscription && $subscription->PlanId && Plan::find($subscription->PlanId)->PlanTypeId != 1) {
                return $subscription->SubscriptionStatus;
            } else {
                return null;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function permission() {
        try {
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            $clientRoleId = $userClientLink->userClient->RoleId ?? "";

            if (!$user) {
                throw new \Exception(__('message.unauthenticated')); //NOSONAR
            } else {
                $roleId = $user->role->RoleId;
                $permissions = null;

                $fetchDepartmentRoleClient = $this->fetchDepartmentRoleClient($user, $roleId, $clientRoleId);
                $department = $fetchDepartmentRoleClient[0];
                $role = $fetchDepartmentRoleClient[1];
                $clientRole = $fetchDepartmentRoleClient[2];

                if ($roleId && $clientRoleId) {
                    $permissions = $this->getPermissions($roleId, $clientRoleId);
                }
                return [
                    'Permissions' => $permissions,
                    'UserRoleId' => $roleId,
                    'ClientRoleId' => $clientRoleId,
                    'UserRoleName' => $role ? $role->UserRoleName : null,
                    'ClientRoleName' => $clientRole ? $clientRole->ClientRoleName : null,
                    'UserRoleStatus' => $role ? $role->UserRoleStatus : null,
                    'UserRoleDesc' => $role ? $role->UserRoleDesc : null,
                    'DepartmentId' => $department?->DepartmentId,
                    'DepartmentName' => $department?->DepartmentName,
                ];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function fetchDepartmentRoleClient($user, $roleId, $clientRoleId)
    {
        try {
            $department = null;
            $role = null;
            $clientRole = null;
            if ($user->department) {
                $department = Department::where('DepartmentId', $user->department->DepartmentId)->first();
            }

            if ($roleId) {
                $role = DB::table('UserRole')->where('UserRoleId', $roleId)->first();
            }

            if ($clientRoleId) {
                $clientRole = DB::table('ClientRole')->where('ClientRoleId', $clientRoleId)->first();
            }
            return [$department, $role, $clientRole];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getPermissions($roleId, $clientRoleId) {
        try {
            return DB::table('v_acl_dashboard_2')
            ->where(['ClientRoleId' => $clientRoleId, 'UserRoleId' => $roleId])
                ->join('ModulePermission as mP', 'mP.ModulePermissionId', '=', 'v_acl_dashboard_2.ModulePermissionId')
                ->select(
                    DB::raw(
                        "m.ApplicationArea, m.ModuleName,
                    TRIM(BOTH '\r' FROM TRIM(BOTH '\n' FROM mP.PermissionName)) as PermissionName,
                    v_acl_dashboard_2.Access, v_acl_dashboard_2.AccessId, mP.PermissionStatus"
                    )
                )
                ->join('Module as m', 'm.ModuleId', '=', 'mP.ModuleId')
                ->get()
                ->groupBy('ModuleName');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function otherInfo() {
        try {
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            $client = $userClientLink->userClient;

            if (!$user) {
                throw new \Exception(__('message.unauthenticated')); //NOSONAR
            } else {
                return [
                    'ProfileComplete' => $client->ProfileComplete,
                    'TempDashboard' => is_null($client->AssetIdConfig) ? true : false,
                    'ClientId' => $client->ClientId,
                    'ClientStatus' => $client->ClientStatus,
                    'EmployeeIdConfig' => $client->EmployeeIdConfig,
                    'LocationIdConfig' => $client->LocationIdConfig,
                    'AssetIdConfig' => $client->AssetIdConfig,
                    'DbNotificationDays' => $client->DbNotificationDays,
                    'HardwareProductLifeYears' => $client->HardwareProductLifeYears
                ];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * this will be deprecated
     * @SuppressWarnings("php:S134")
     */
    public function userDetails($user) { //NOSONAR
        try {
            if ($user) {
                $clientLink = $user->userClientLink;
                $clientId = $clientLink->ClientId;
                $clientRoleId = $clientLink->userClient->RoleId ?? "";
                $department = $location = null;

                if ($user->department) {
                    $department = Department::where('DepartmentId', $user->department->DepartmentId)->first();
                }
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
                        if (!isset($retrieveCard->last4)) {
                            $planSlot = null; // keeping null so that user can buy new plan
                        } else {
                            $planType = $plan ? $plan->PlanTypeId : null;
                            if ($planType != COMMERCIAL) {
                                $subscriptionItem = $this->stripe->subscriptionItems->retrieve($subscription->SlotSubscriptionItemStripeId, []);
                                $planSlot = PlanSlot::find($subscription->PlanSlotId);
                                if (isset($subscriptionItem->price) && (($subscription->BillingType === Plan::MONTH && $subscriptionItem->price->id !== $planSlot->MonthPriceId) || ($subscription->BillingType === Plan::YEAR && $subscriptionItem->price->id !== $planSlot->YearPriceId))) {
                                    $planSlot = null; // keeping null so that user can buy new plan
                                } else {
                                    $planSlot = $planSlot->PlanSlotId;
                                }
                            } else {
                                $planSlot = null; // keeping null so that user can buy new plan
                            }
                        }
                    } catch (\Exception $e) {
                        Log::channel('stripe')->error('Inside userDetailsMethod');
                        Log::channel('stripe')->error($e->getMessage());
                        $planSlot = null; // keeping null so that user can buy new plan
                    }
                }
                $roleId = $user->role->RoleId;

                if ($roleId && $clientRoleId) {
                    $permissions = DB::table('v_acl_dashboard_2')
                        ->where(['ClientRoleId' => $clientRoleId, 'UserRoleId' => $roleId])
                        ->join('ModulePermission as mP', 'mP.ModulePermissionId', '=', 'v_acl_dashboard_2.ModulePermissionId')
                        ->select(DB::raw("m.ApplicationArea,m.ModuleName,  TRIM(BOTH '\r' FROM TRIM(BOTH '\n' FROM mP.PermissionName)) as PermissionName,v_acl_dashboard_2.Access,v_acl_dashboard_2.AccessId,mP.PermissionStatus"))
                        ->join('Module as m', 'm.ModuleId', '=', 'mP.ModuleId')->get()->groupBy('ModuleName');
                }

                $profilePic = UserClientLink::where('ClientId', $user->userClientLink->ClientId)->first()->user->ProfilePic;

                // this will use to know if aiDentify is connected or not. for now it will use for stress dashboard in frontend app
                $isAiDentifyHasAssets = false;
                try {
                    $req = (object) ['connectorName' => 'AAD'];
                    $req->connectorName = 'AAD';
                    $aadConnector = $this->subscriptionConnectors->getConnectorDetails($req);

                    if (!empty($aadConnector['connectorDetails'])) {
                        $isAiDentifyHasAssets = true;
                    }                
                } catch (\Exception $e) {
                    Log::channel('aad_logs_channel')->error($e->getMessage());
                }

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
                        'ProfilePic' => $profilePic != null ? Storage::disk(S3_PUBLIC_BUCKET)->temporaryUrl('images/' . $profilePic, now()->addWeek()) : null,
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
                        'LocationTypeName' => $user->location ? $user->location->LocationTypeName : '',
                        'isAiDentifyHasAssets' => $isAiDentifyHasAssets
                    ]
                );
                Redis::expire('user:' . $user->userId, 3600);
                return $res;
            }
        } catch (\Exception $e) {
            Log::info("exception found in userDetail", $e->getMessage());
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //this will be deprecated
    public function retrieveSubs($subs)
    {
        try {
            return $this->stripe->subscriptions->retrieve(
                $subs->SubscriptionStripeId,
                []
            );
        } catch (\Exception $e) {
            Log::channel('stripe')->error('Inside retrieveSubs');
            Log::channel('stripe')->error($e->getMessage());
            $data = new \stdClass;
            $data->cancel_at_period_end = '';
            return $data;
        }
    }

    //this will be deprecated
    public function retrieveCard($subscription) {
        try {
            $retrievecustomer = $this->stripe->customers->retrieve(
                $subscription->CustomerStripeId,
                []
            );

            // this is old users, new users will not have payment methods, they will have source
            if ($retrievecustomer->invoice_settings->default_payment_method) {
                $paymentMethods = $this->stripe->customers->allPaymentMethods(
                    $subscription->CustomerStripeId,
                    [
                        'type' => 'card',
                        'limit' => 20
                    ],
                );
                foreach ($paymentMethods['data'] as $paymentMethod) {
                    $this->stripe->paymentMethods->detach(
                        $paymentMethod['id'],
                        []
                    );
                }
            }

            if (!$retrievecustomer->default_source) {
                // create a default source for old users
                // this will be executed only for old users, new users will not have this
                return $this->stripe->customers->createSource(
                    $subscription->CustomerStripeId,
                    ['source' => createToken()]
                );
            }

            return $this->stripe->customers->retrieveSource(
                $subscription->CustomerStripeId,
                $retrievecustomer->default_source,
                []
            );
        } catch (\Exception $e) {
            Log::channel('stripe')->error('Inside retrieveCard');
            Log::channel('stripe')->error($e->getMessage());
            return new \stdClass;
        }
    }
}
