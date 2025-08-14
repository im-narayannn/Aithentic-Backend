<?php

namespace App\Services\v8;

use App\Events\v8\ExportFiles;
use App\Jobs\v8\AssetTriggerJob;
use App\Events\v8\PaymentError;
use App\Jobs\v8\LimitExceedEmail;
use App\Jobs\v8\SubscriptionAlert;
use App\Jobs\v8\SystemAlert;
use App\Models\{
    Transaction\Plan,
    Transaction\PlanSlot as PlanSlotModel,
    Transaction\Subscription as SubscriptionModel,
    User\UserClientLink,
    Address\AddressBook,
    User\User as UserModel,
};
use App\Models\Company\CompanyAddress;
use App\Models\Contract\Contract;
use App\Models\Request\CancellationRequest;
use App\Models\Request\SuspendRequest;
use App\Models\Technology\ItemTech;
use App\Models\Transaction\Invoice;
use App\Models\Transaction\SubscriptionLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use App\Services\v8\Technology as TechnologyService;
use Symfony\Component\HttpFoundation\Response;
use App\Mail\MakePayment;
use App\Models\Clients\Client;
use App\Models\Transaction\InvoiceLog;
use App\Models\User\UserInviteEmail;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use App\Models\Transaction\Subscription;
use stdClass;
use App\Services\v8\OCSAgentService;
use Illuminate\Http\Request;

class Payment
{
    /**
     * @var \Stripe\StripeClient
     */
    protected $stripe;

    protected $authService;
    protected $tech;
    protected $defaultCard;
    private const OS_WINDOWS = 'windows';
    private const IS_ONLY_FOR_CONFIG = 'true';

    public function __construct()
    {
        $this->stripe = new \Stripe\StripeClient(config('app.STRIPE_SECRET'));
        $this->authService = new Authenticate;
        $this->tech = new TechnologyService();
    }

    public function createCustomer($req)
    {
        try {
            return $this->stripe->customers->create([
                'name' => $req->FirstName . ' ' . $req->LastName,
                "address" => [
                    "city" => $req->City,
                    "country" => $req->Country,
                    "line1" => $req->AddressLine1,
                    "line2" => $req->AddressLine2,
                    "postal_code" => $req->ZipCode,
                    "state" => $req->State
                ],
                'email' => $req->Email
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function createPaymentIntent($req, $amount, $user, $plan, $planSlot, $items, $clientId, $reqObj)
    {
        try {
            $subscription = $user->userClientLink->subscription;
            if (!$subscription || !($subscription && $subscription->CustomerStripeId)) {
                $customerId = $this->createCustomer($req)->id;
            } else {
                try {
                    if ($subscription && $subscription->CustomerStripeId) {
                        $this->stripe->customers->retrieve($subscription->CustomerStripeId);
                    }
                    $customerId = $subscription->CustomerStripeId;
                } catch (\Stripe\Exception\InvalidRequestException $e) {
                    \Log::channel('stripe')->error('Inside createPaymentMethod');
                    \Log::channel('stripe')->error($e->getMessage());
                    $customerId = $this->createCustomer($req)->id;
                }
            }

            if (!$req->CardId) { // if no cardid from request, then it means new card being created
                $card = $this->stripe->customers->createSource(
                    $customerId,
                    [
                        'source' => $this->checkCardExists($customerId, $req->stripe_token, $this->stripe->tokens->retrieve(
                            $req->stripe_token,
                            []
                        ), $req->PaymentType)
                    ]
                );

                if ($req->PaymentType == BANK) {
                    $verifyBank = $this->stripe->customers->verifySource(
                        $customerId,
                        $card->id,
                        ['amounts' => [32, 45]]
                    );
                }
            } else {
                $this->stripe->customers->update(
                    $customerId,
                    ['default_source' => $req->CardId]
                );
            }
            if ($amount == 0 || $plan->Trial) {
                if ($req->PaymentType == BANK) {
                    return $this->stripe->setupIntents->create([
                        'payment_method' => $card->id,
                        'customer' => $customerId,
                        'payment_method_types' => ['us_bank_account'],
                        'metadata' => [
                            'OTF' => true,
                            'plan' => json_encode($plan),
                            'planSlot' => json_encode($planSlot),
                            'items' => json_encode($items),
                            'clientId' => $clientId,
                            'amount' => $amount,
                            'req' => json_encode($reqObj)
                        ],
                        'mandate_data' => [
                            'customer_acceptance' => [
                                'type' => 'online',
                                'online' => [
                                    'user_agent' => $_SERVER['HTTP_USER_AGENT'],
                                    'ip_address' => $_SERVER['REMOTE_ADDR'] // Include browser IP address
                                ]
                            ]
                        ],
                        'confirm' => true
                    ]);
                } else {
                    $setupIntent = $this->stripe->setupIntents->create([
                        'payment_method' => $card->id,
                        'customer' => $customerId,
                        'metadata' => [
                            'OTF' => true,
                            'plan' => json_encode($plan),
                            'planSlot' => json_encode($planSlot),
                            'items' => json_encode($items),
                            'clientId' => $clientId,
                            'amount' => $amount,
                            'req' => json_encode($reqObj)
                        ],
                        'automatic_payment_methods' => [
                            'enabled' => true,
                            'allow_redirects' => 'never'
                        ] // needed to create setup payment
                    ]);
                    return $this->stripe->setupIntents->confirm($setupIntent->id, []);
                }
            }
            return (object)[
                'customer' => $customerId
            ];
        } catch (\Stripe\Exception\CardException $e) {
            PaymentError::dispatch(PAYMENT_FAILED, __('message.' . ($e->getError()->decline_code ?? $e->getError()->code)), $user, ADD, $user->UserId);
            throw new \Exception($e->getMessage()); //NOSONAR
        } catch (\Stripe\Exception\ApiErrorException $e) {
            if ($e->getError()->code == BANK_ACCOUNT_EXISTS) {
                PaymentError::dispatch(PAYMENT_FAILED, $e->getMessage(), auth('api')->user(), ADD, auth('api')->user()->UserId);
                throw new \Exception($e->getMessage()); //NOSONAR
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /*
     assuming maximum 100 cards added in stripe
     and fingerprint of new card to be validated against all the added cards
     if found return its card id
    */
    private function checkCardExists($customerId, $token, $card, $type = 'Card') {
        try {
            $type = $type != 'Card' ? BANK_ACCOUNT : 'card';
            $cards = $this->stripe->customers->allSources(
                $customerId,
                ['object' => $type, 'limit' => 100]
            )->data;

            $defaultCard = $this->stripe->customers->retrieve(
                $customerId
            )->default_source;

            foreach ($cards as $addedCard) {
                if ($addedCard->fingerprint == $card->{$type}->fingerprint) {
                    if ($type == 'card') {
                        $this->stripe->customers->deleteSource($customerId, $addedCard->id);
                    }
                    if ($defaultCard == $addedCard->id) {
                        $this->defaultCard = $card;
                    }
                }
            }
            return $token;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    public function limitExceedEmail($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            LimitExceedEmail::dispatch($clientId);
            getHelperFunctions()->logEmailSent('limitExceedEmail', $clientId, null);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    // TODO: Refactor this function to remove complexity and improve readability
    public function createSubscription($req)
    {
        try {
            $ocs = new OCSAgentService();
            $configRequest = new Request;
            $configRequest->replace([
                'os' => self::OS_WINDOWS,
                'isOnlyForConfig' => self::IS_ONLY_FOR_CONFIG
            ]);
            DB::beginTransaction();
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            $plan = Plan::find($req->PlanId);
            $selectedPlanType = $userClientLink->subscription ? Plan::find($userClientLink->subscription->PlanId)->PlanTypeId : null;
            if ($userClientLink->subscription && $userClientLink->subscription->SubscriptionStripeId) {
                try {
                    $data = $this->stripe->subscriptions->retrieve($userClientLink->subscription->SubscriptionStripeId)->items->data;
                    if (findPlanSlots($data[0]->plan->id)) {
                        throw new \Exception(__('message.open_invoice_mail'), Response::HTTP_UNPROCESSABLE_ENTITY);
                    } elseif ($plan->PlanTypeId != COMMERCIAL && $selectedPlanType != null && $selectedPlanType != COMMERCIAL) {
                        Subscription::where('ClientId', $userClientLink->ClientId)->update(['PlanSlotId' => null, 'SubscriptionStripeId' => null, 'SlotSubscriptionItemStripeId' => null]);
                        $this->stripe->subscriptions->cancel($userClientLink->subscription->SubscriptionStripeId);
                    }
                } catch (\Stripe\Exception\InvalidRequestException $e) {
                    \Log::channel('stripe')->error($e->getMessage());
                }
            }
            $clientId = $userClientLink->ClientId;
            $planSlot = PlanSlotModel::find($req->PlanSlotId);

            if (!$planSlot && $plan->PlanTypeId == COMMERCIAL) {
                $planSlot = Plan::where('PlanId', $req->PlanId)
                    ->selectRaw('
                        MaxAssets,
                        MonthPriceId,
                        MonthPrice as MonthlyPrice,
                        YearPriceId,
                        YearPrice as AnnualPrice,
                        null as PlanSlotId
                    ')->first();
            }

            $techCount = TechnologyService::getTechCount($req)['TechnologyCount'];

            //user cannot have new subscription with lesser assets than already purchased(expired) plan
            if ($plan->PlanTypeId != COMMERCIAL && $userClientLink->subscription && $userClientLink->subscription->MaxAssets && $planSlot->MaxAssets < $techCount) {
                PaymentError::dispatch(PAYMENT_FAILED, __('message.choose_plan_greater_than_assets', ['assets' => $userClientLink->subscription->MaxAssets]), $user, ADD, $user->UserId);
                throw new \Exception(__('message.choose_plan_greater_than_assets', ['assets' => $userClientLink->subscription->MaxAssets]), Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            if ($req->PlanType == Plan::MONTH) {
                $priceId = $planSlot->MonthPriceId;
                $price = $planSlot->MonthlyPrice;
            } else {
                $priceId = $planSlot->YearPriceId;
                $price = $planSlot->AnnualPrice;
            }
            $items = array(['price' =>  $priceId]);
            $planObj = new stdClass;
            $planObj->PlanId = $plan->PlanId;
            $planObj->Trial = $plan->Trial;
            $planObj->PlanTypeId = $plan->PlanTypeId;
            $planSlotObj = new stdClass;
            $planSlotObj->PlanSlotId = $planSlot->PlanSlotId;
            $planSlotObj->MaxAssets = $planSlot->MaxAssets;
            $planSlotObj->PriceId = $priceId;
            $reqObj = new stdClass;
            $reqObj->AddressLine1 = $req->AddressLine1;
            $reqObj->AddressLine2 = $req->AddressLine2;
            $reqObj->City = $req->City;
            $reqObj->Country = $req->Country;
            $reqObj->ZipCode = $req->ZipCode;
            $reqObj->PlanType = $req->PlanType;
            $reqObj->State = $req->State;
            $reqObj->UserId = $user->UserId;
            $reqObj->CompanyId = $userClientLink->CompanyId;
            $subObj = [
                'customer' => $this->createPaymentIntent($req, $price * 100, $user, $planObj, $planSlotObj, $items, $clientId, $reqObj)->customer,
                'items' => [
                    $items
                ]
            ];

            if (!$plan->Trial && $price > 0) {
                if ($plan->PlanTypeId != COMMERCIAL  && $selectedPlanType == null && $selectedPlanType != COMMERCIAL) {
                    $res = $this->stripe->subscriptions->create($subObj);
                } elseif ($plan->PlanTypeId == COMMERCIAL && $selectedPlanType != null && $selectedPlanType == COMMERCIAL) {
                    $res = $this->stripe->subscriptions->create($subObj);
                } else {
                    $subObj = [
                        'items' => [
                            [
                                'id' => $userClientLink->subscription->BasicSubscriptionItemStripeId,
                                'price' => $priceId
                            ]
                        ],
                        'billing_cycle_anchor' => 'now'
                    ];
                    $res = $this->stripe->subscriptions->update($userClientLink->subscription->SubscriptionStripeId, $subObj);
                }
                $getSubInfo = $this->createPaymentInfo($res, null, $res->items->data[0]->id, $req, $res->customer, $plan, $planSlot, $user, $clientId);
                if ($res->status == SubscriptionModel::STRIPE_ACTIVE || $res->status == SubscriptionModel::STRIPE_TRIALING) {
                    $getSubInfo['SubscriptionStatus'] = 'Active';
                    $getSubInfo['StripeStatus'] = $res->status;
                    $subs = SubscriptionModel::updateOrCreate(['SubscriptionId' => $getSubInfo['SubscriptionId']], $getSubInfo);
                    if ($res->status == SubscriptionModel::STRIPE_TRIALING) {
                        SubscriptionLog::create($subs->toArray());
                    }
                    Client::where('ClientId', $clientId)->update(['ProfileComplete' => Client::COMPLETE]);
                    DB::commit();
                    $ocs->getAction($configRequest, 'generateExecutable');
                    return true;
                } else {
                    $getSubInfo['SubscriptionStatus'] = 'Inactive';
                    $getSubInfo['StripeStatus'] = $res->status;
                    $subs = SubscriptionModel::updateOrCreate(['SubscriptionId' => $getSubInfo['SubscriptionId']], $getSubInfo);
                    SubscriptionLog::create($subs->toArray());
                    DB::commit();
                    return false;
                }
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), (int)$e->getCode());
        }
    }

    public function createPaymentInfo($subs, $basicSubsItemId, $slotSubsItemId, $req, $cusId, $getPlan, $getPlanSlot, $user, $clientId)
    {
        try {
            $data = [
                'PlanSlotId' => $getPlanSlot->PlanSlotId,
                'PlanId' => $getPlan->PlanId,
                'MaxAssets' => $getPlanSlot->MaxAssets,
                'BillingType' => $req->PlanType,
                'SubscriptionStripeId' => $subs->id,
                'SlotSubscriptionItemStripeId' => $getPlan->PlanTypeId != COMMERCIAL ? $slotSubsItemId : null,
                'BasicSubscriptionItemStripeId' => $getPlan->PlanTypeId == COMMERCIAL ? $slotSubsItemId : null,
                'CurrencyId' => '1',
                'ExchangeRate' => '1',
                'CustomerStripeId' => $cusId,
                'ClientId' => $clientId,
                'PlanStartDate' => date_format(date_create_from_format("U", $subs->current_period_start), 'Y-m-d H:i:s'),
                'NextBillingDate' => date_format(date_create_from_format("U", $subs->current_period_end), 'Y-m-d H:i:s'),
                'PlanEndDate' => '9999-01-01',
                'PaymentMethod' => $req->PaymentType,
                'CreatedAt' => Carbon::now('UTC'),
                'UpdatedAt' => Carbon::now('UTC')
            ];
            if ($subs->trial_end) {
                $data['TrialEndingDate'] = date_format(date_create_from_format("U", $subs->trial_end), 'Y-m-d H:i:s');
            } else {
                $data['TrialEndingDate'] = Carbon::now('UTC')->toDateTimeString();
            }
            $subs = SubscriptionModel::where('ClientId', $clientId)->first();
            if (!$subs) { //elseif subscription does not, then create it
                $billingAddress = $this->billingAddress($req);
                $data['SubscriptionId'] = null;
                $data['CompanyAddressId'] = $billingAddress->CompanyAddressId;
            } else {
                $data['SubscriptionId'] = $subs->SubscriptionId;
                $data['CompanyAddressId'] = $subs->CompanyAddressId;
            }
            return $data;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    public function freePlan($req)
    {
        try {
            $future_timestamp_month = strtotime("+1 month");
            $afteronemonth = date('Y-m-d', $future_timestamp_month);
            DB::beginTransaction();
            $getPlan = Plan::where(['PlanName' => $req->Name, 'ClientRoleId' => $req->RoleId])->first();
            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;
            if ($getPlan) {
                $billingAddress = $this->billingAddress($req);
                $data = [
                    'PlanId' => $getPlan->PlanId,
                    'MaxAssets' => $getPlan->MaxAssets,
                    'BillingType' => SubscriptionModel::FREEPLAN,
                    'Price' => 0,
                    'CurrencyId' => '1',
                    'ExchangeRate' => '1',
                    'ClientId' => $clientId,
                    'TrialEndingDate' => '9999-01-01',
                    'PlanStartDate' => date("Y-m-d"),
                    'NextBillingDate' => $afteronemonth,
                    'CompanyAddressId' => $billingAddress->CompanyAddressId,
                    'PlanEndDate' => '9999-01-01',
                ];
                $res = SubscriptionModel::create($data);
                $this->createSubsAlert($clientId, 'Create', $res->SubscriptionId, SubscriptionModel::FREEPLAN, $user->userId);
                if ($res) {
                    DB::commit();
                    return true;
                } else {
                    DB::rollBack();
                    return false;
                }
            } else {
                DB::rollBack();
                return false;
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * upgrade or downgrade, common method for both
     */
    public function upgradeOrDowngrade($req) //NOSONAR
    {
        try {
            $user = auth('api')->user();
            $getSubscription = $user->userClientLink->subscription;
            $clientId = $user->userClientLink->ClientId;

            if ($getSubscription->MaxAssets <= $req->MaxAssets) {
                $upgrade = $this->upgrade($req, $getSubscription);
                $arr['data'] = $upgrade;
                $arr['message'] = $req->Type == 'info' ? __('message.invoice_info') : ($upgrade ? __('message.upgrade_successful') : __('message.upgrade_failed'));
                $arr['status'] = $req->Type == 'info' ? Response::HTTP_OK : ($upgrade ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
            } elseif ($req->PlanSlotId === $getSubscription->PlanSlotId && $req->PlanType === $getSubscription->PlanType) {
                $arr['data'] = null;
                $arr['message'] = __('message.no_change');
                $arr['status'] = Response::HTTP_OK;
            } else {
                $downgrade = $this->downgrade($req, $getSubscription);
                $arr['data'] = $downgrade;
                $arr['message'] = $req->Type == 'info' ? __('message.invoice_info') : ($downgrade ? __('message.downgrade_successful') : __('message.downgrade_failed'));
                $arr['status'] = $req->Type == 'info' ? Response::HTTP_OK : ($downgrade ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            updateUserRedis($user->UserId);
            return $arr;
        } catch (\Stripe\Exception\CardException $e) {
            \Log::info('failed p');
            PaymentError::dispatch(PAYMENT_FAILED, __('message.' . ($e->getError()->decline_code ?? $e->getError()->code)), $user, ADD, $user->UserId);
            throw new \Exception($e->getMessage()); //NOSONAR
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create subscription alert and insert data in alert table
     */
    public function createSubsAlert($clientId, $type, $subscriptionId, $billingType, $userId, $maxAssets, $planName)
    {
        try {
            getHelperFunctions()->logEmailSent('createSubsAlert', $userId, null);
            SubscriptionAlert::dispatch($clientId, $type, $subscriptionId, $billingType, $userId, $maxAssets, $planName);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create upcoming invoice with upgrade charges
     * sameBasicPlan means whether moving from monthly to yearly, true means plan not changed i.e monthly to monthly
     * purchaseSlot means purchasing new slot during upgrade or upgrading from one slot to other, true means purchasing new slot
     * noSlot means user may not choose any slot during dasic plan purchase or plan upgrade(month to year)
     */
    public function createUpcomingInvoice($req, $subs, $planSlot, $trialDate) //NOSONAR
    {
        try {
            $plan = Plan::where('PlanId', $subs->PlanId)->first();
            $items = [
                [
                    'id' => $subs->SlotSubscriptionItemStripeId ? $subs->SlotSubscriptionItemStripeId : $subs->BasicSubscriptionItemStripeId,
                    'price' => $req->PlanType == Plan::MONTH ? ($req->MaxAssets === $plan->MaxAssets ? $plan->MonthPriceId : $planSlot->MonthPriceId) : ($req->MaxAssets === $plan->MaxAssets ? $plan->YearPriceId : $planSlot->YearPriceId)
                ]
            ];
            if ($subs->SlotSubscriptionItemStripeId && $subs->BasicSubscriptionItemStripeId) {
                try {
                    $item = $this->stripe->subscriptionItems->retrieve(
                        $subs->BasicSubscriptionItemStripeId,
                        []
                    );
                    if ($item->subscription === $subs->SubscriptionStripeId) {
                        array_push($items, ['id' => $subs->BasicSubscriptionItemStripeId, 'deleted' => true]);
                    }
                } catch (\Exception $e) {
                    \Log::channel('stripe')->info('Inside create upcoming invoice');
                    \Log::channel('stripe')->info('Basic subscription slot id not found');
                }
            }
            $invoice = [
                'customer' => $subs->CustomerStripeId,
                'subscription' => $subs->SubscriptionStripeId,
                'subscription_items' => [$items]
            ];

            $currTime = Carbon::now('UTC')->timestamp;
            //if user is in trial period
            if ($trialDate > $currTime) {
                $invoice['subscription_proration_behavior'] = 'none';
                $invoice['subscription_trial_end'] = $trialDate;
                $res = $this->stripe->invoices->upcoming($invoice);
                if (
                    date_format(date_create_from_format("U", $currTime), "Y-m-d") ==
                    date_format(date_create_from_format("U", $res->next_payment_attempt), "Y-m-d")
                ) {
                    $message = 'Invoice will be generated now as you are changing the billing cycle, but we will not charge you any amount now as you are in trial period but you will be charged from next payment date';
                } else {
                    $message = 'We will not charge you any amount now, as you are in trial period but you will be charged from next payment date';
                }
            } else {
                $invoice['subscription_proration_behavior'] = 'always_invoice';
                $invoice['subscription_billing_cycle_anchor'] = 'now';
                $res = $this->stripe->invoices->upcoming($invoice);
                $toBeCharged = $res->amount_due ? '$' . $res->amount_due / 100 : ($res->ending_balance < 0 ? '-$' . str_replace('-', '', $res->ending_balance / 100) : '$' . $res->ending_balance);
                if (strpos($toBeCharged, '-') === false) {
                    $message = 'We will be charging you ' . $toBeCharged . ' now. Please select payment method to proceed.';
                } else {
                    $message = 'Your previous plan had more amount than current selected one. So, ' . $toBeCharged . ' will be adjusted in next invoice. Please select payment method to proceed.';
                }
            }

            return [
                'NextBillingDate' => $trialDate > $currTime ? date_format(date_create_from_format("U", $res->next_payment_attempt), "Y-m-d H:i:s") : now('UTC')->toDateTimeString(),
                'Trial' => $trialDate > $currTime,
                'LastBillingDate' => $subs->PlanStartDate,
                'Message' => $message
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * upgrade method
     * get data from user, client, subscription, plan, planslot table
     */
    public function upgrade($req, $getSubscription)
    {
        try {
            DB::beginTransaction();
            $getPlan = Plan::find($req->PlanId);
            $getPlanSlot = PlanSlotModel::find($req->PlanSlotId);
            $trialDate = date_format(date_create_from_format("Y-m-d H:i:s", $getSubscription->TrialEndingDate), "U");
            $upgradeInfo = null;
            if (is_null($req->Type)) {
                $this->stripe->customers->update(
                    $getSubscription->CustomerStripeId,
                    ['default_source' => $req->CardId]
                );
            }
            $updateData = [
                'MaxAssets' => $req->MaxAssets,
                'BillingType' => $req->PlanType,
            ];

            if ($req->ItemTechId && count($req->ItemTechId) && $req->MaxCountToActivate < count($req->ItemTechId)) {
                throw new \Exception(__('message.more_assets_than_subs'), Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            if ($req->ItemTechId && count($req->ItemTechId)) {
                // mark only in ContractItemTech as for partner we are using this table as intermidate to check for assets
                // if end user mark assets in both ItemTech and ContractItemTech table
                ItemTech::where('ClientId', auth('api')->user()->userCLientLink->ClientId)->whereIn('ItemTechId', $req->ItemTechId)->update(['ItemTechStatus' => ACTIVE]);
                DB::table('ContractItemTech')->whereIn('ItemTechId', $req->ItemTechId)->update(['ContractItemTechStatus' => ACTIVE]);
                $partners = Contract::where('ClientIdFrom', auth('api')->user()->userCLientLink->ClientId)
                    ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                    ->pluck('ClientIdTo')->toArray();
                Redis::set('updateTechChart: ' . auth('api')->user()->userCLientLink->ClientId, json_encode($partners));
                AssetTriggerJob::dispatch(auth('api')->user()->userCLientLink->ClientId);
            }

            //purchasing slot during upgrade
            //cases which will never occur
            //user already has basic+slot but during upgrade totalassets param is 20 from frontend
            if ($req->has('Type') && $req->Type == 'info') {
                return $this->createUpcomingInvoice($req, $getSubscription, $getPlanSlot, $trialDate);
            }
            // Determine the price ID based on MaxAssets and PlanType
            $priceIdForYear = ($req->MaxAssets === $getPlan->MaxAssets)
            ? $getPlan->YearPriceId
            : $getPlanSlot->YearPriceId;

            $priceIdForMonth = ($req->MaxAssets === $getPlan->MaxAssets)
            ? $getPlan->MonthPriceId
            : $getPlanSlot->MonthPriceId;

            // Determine the final price ID based on PlanType
            $priceId = ($req->PlanType == Plan::MONTH)
            ? $priceIdForMonth
            : $priceIdForYear;

            // Use $priceId in the function call
            $upgradeInfo = $this->updateSubscription(
                    $getSubscription->SubscriptionStripeId,
                    $priceId,
                    $getSubscription->SlotSubscriptionItemStripeId,
                    $getSubscription->BasicSubscriptionItemStripeId,
                    $trialDate
                );
            $updateData['PlanSlotId'] = $getPlanSlot->PlanSlotId;
            $updateData['PlanId'] = $getPlan->PlanId;
            $updateData['SlotSubscriptionItemStripeId'] = $upgradeInfo->items->data[0]->id;
            //setting null only for old subscription
            $updateData['BasicSubscriptionItemStripeId'] = null;

            $updateData['UpdatedAt'] = Carbon::now('UTC');

            $res = SubscriptionModel::where('SubscriptionId', $getSubscription->SubscriptionId)->update($updateData);
            if ($res) {
                DB::commit();
                return $upgradeInfo->status === "past_due" ? false : true;
            } else {
                DB::rollBack();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    public function updateSubscription($subsId, $priceId, $slotSubsId, $basicSubsId, $trialDate)
    {
        try {
            $items = [];

            $items = array(['id' => $slotSubsId ? $slotSubsId : $basicSubsId, 'price' => $priceId]);

            if ($basicSubsId && $slotSubsId) {
                //if basic slot id present it means user has old addition logic
                try {
                    //check if that basic subscription id is present, as now only slot subscription id will be present
                    $item = $this->stripe->subscriptionItems->retrieve(
                        $basicSubsId,
                        []
                    );
                    if ($item->subscription === $subsId) {
                        array_push($items, ['id' => $basicSubsId, 'deleted' => true]);
                    }
                } catch (\Exception $e) {
                    //if not pesent in stripe then exception will be thrown and we will not send it in deleted item
                    \Log::channel('stripe')->info('Inside update subscription');
                    \Log::channel('stripe')->info('Basic subscription slot id not found');
                }
            }

            $subs = [];

            $currTime = Carbon::now('UTC')->timestamp;
            //if user is in trial period
            if ($trialDate > $currTime) {
                $subs['billing_cycle_anchor'] = 'unchanged';
            } else {
                $subs['billing_cycle_anchor'] = 'now';
            }

            $subs['items'] = $items;

            return $this->stripe->subscriptions->update(
                $subsId,
                $subs
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function downgrade($req, $subs) //NOSONAR
    {
        try {
            $getPlan = Plan::find($req->PlanId);
            $getPlanSlot = PlanSlotModel::find($req->PlanSlotId);
            $trialDate = date_format(date_create_from_format("Y-m-d H:i:s", $subs->TrialEndingDate), "U");
            if ($req->has('Type') && $req->Type == 'info') {
                return $this->createUpcomingInvoice($req, $subs, $getPlanSlot, $trialDate);
            }
            if (is_null($req->Type)) {
                $this->stripe->customers->update(
                    $subs->CustomerStripeId,
                    ['default_source' => $req->CardId]
                );
            }

            if ($req->PlanType == Plan::MONTH) {
                $priceId = ($req->MaxAssets === $getPlan->MaxAssets)
                    ? $getPlan->MonthPriceId
                    : $getPlanSlot->MonthPriceId;
            } else {
                $priceId = ($req->MaxAssets === $getPlan->MaxAssets)
                    ? $getPlan->YearPriceId
                    : $getPlanSlot->YearPriceId;
            }

            // Update the subscription with the determined price ID
            $res = $this->updateSubscription(
                $subs->SubscriptionStripeId,
                $priceId,
                $subs->SlotSubscriptionItemStripeId,
                $subs->BasicSubscriptionItemStripeId,
                $trialDate
            );

            $subsRes = SubscriptionModel::where('SubscriptionId', $subs->SubscriptionId)->update([
                'MaxAssets' => $req->MaxAssets, //using it for future reference
                'BillingType' => $req->PlanType,
                'UpdatedAt' => Carbon::now('UTC'),
                'BasicSubscriptionItemStripeId' => null, //setting null for old users,
                'PlanId' => $req->PlanId,
                'PlanSlotId' => $req->PlanSlotId
            ]);
            //check whether there are some assets to be marked as Inactive
            // it will execute only if user selected some assets
            if ($req->ItemTechId) {
                // check whether user is partner, if yes then mark assets only in ContractItemTech
                // mark only in ContractItemTech as for partner we are using this table as intermidate to check for assets
                // if end user mark assets in both ItemTech and ContractItemTech table
                ItemTech::where('ClientId', auth('api')->user()->userCLientLink->ClientId)->whereIn('ItemTechId', $req->ItemTechId)->update(['ItemTechStatus' => 'Inactive']);
                DB::table('ContractItemTech')->whereIn('ItemTechId', $req->ItemTechId)->update(['ContractItemTechStatus' => 4]);
                $partners = Contract::where('ClientIdFrom', auth('api')->user()->userCLientLink->ClientId)
                    ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                    ->pluck('ClientIdTo')->toArray();
                Redis::set('updateTechChart: ' . auth('api')->user()->userCLientLink->ClientId, json_encode($partners));
                AssetTriggerJob::dispatch(auth('api')->user()->userCLientLink->ClientId);
            }
            if ($subsRes) {
                DB::commit();
                return $res->status === "past_due" ? false : true;
            } else {
                DB::rollBack();
            }
        } catch (\Stripe\Exception\CardException $e) {
            \Log::info('failed p');
            PaymentError::dispatch(PAYMENT_FAILED, __('message.' . ($e->getError()->decline_code ?? $e->getError()->code)), auth('api')->user(), ADD, auth('api')->user()->UserId);
            throw new \Exception($e->getMessage()); //NOSONAR
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * cancel current subscription at the end of current cycle
     */
    public function cancelSubscription($req)
    {
        try {
            $subscription = auth('api')->user()->userClientLink->subscription;
            $canceled = $this->stripe->subscriptions->update(
                $subscription->first()->SubscriptionStripeId,
                [
                    ['cancel_at_period_end' => true]
                ]
            );
            return $canceled->cancel_at_period_end;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //update address here as db changed
    public function BillingInfo($req)
    {
        try {
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            $subscription = $userClientLink->subscription;
            $plan = Plan::find($subscription->PlanId);
            if ($subscription) {
                $data = [
                    'TeamMember' => count(findTeamMembers($userClientLink->ClientId)),
                    'Partner' => findPartners($userClientLink->ClientId),
                    'CurrentPlan' => $subscription->BillingType,
                    'NextBillingDate' => date('Y-m-d H:i:s', strtotime($subscription->NextBillingDate . ' UTC')),
                    'Company' => $userClientLink->userCompany->CompanyName
                ];
                $data['Status'] = SuspendRequest::where('SubscriptionId', $subscription->SubscriptionId)
                    ->whereNotIn('Status', [SuspendRequest::CANCEL_REACTIVATED, SuspendRequest::SUSPEND_REACTIVATED, SuspendRequest::SUSPEND_REQUEST_WITHDRAWN, SuspendRequest::CANCEL_REQUEST_WITHDRAWN])
                    ->pluck('Status')->toArray();
                $isSuspendRequested = SuspendRequest::where('SubscriptionId', $subscription->SubscriptionId)
                    ->where('Status', SuspendRequest::SUSPEND_REQUESTED)
                    ->orderBy('UpdatedAt', 'desc')->first();
                $isCancelRequested = CancellationRequest::where('ClientId', $userClientLink->ClientId)
                    ->where('Status', CancellationRequest::REQUEST_PENDING)
                    ->first();
                $data['SuspendEffective'] = $isSuspendRequested ? $isSuspendRequested->SuspendRequestStartDate : '-';
                $data['isCancelledRequested'] = $isCancelRequested ? true  : false;
                if ($subscription->BillingType == Plan::MONTH || $subscription->BillingType == PLAN::YEAR) {
                    $stripeSubs = $this->authService->retrieveSubs($subscription);
                    $retrieveCard = $this->authService->retrieveCard($subscription);
                    $data['PaymentMethod'] = isset($retrieveCard->last4) ? $retrieveCard->last4 : '-';
                    $data['ExpiryMonth'] = isset($retrieveCard->last4) ? $retrieveCard->exp_month : '-';
                    $data['ExpiryYear'] = isset($retrieveCard->last4) ? $retrieveCard->exp_year : '-';
                    $data['AmountPaid'] = isset($stripeSubs->id) ? $this->retrieveLatestInvoice($stripeSubs)->amount_paid / 100 : '-';
                    $data['AmountDue'] = isset($stripeSubs->status) ? ($stripeSubs->status != SubscriptionModel::CANCELED ? $this->retrieveUpcomingInvoice($subscription)->amount_due / 100 : '-') : '-';
                    $data['Trial'] = isset($stripeSubs->status) ? $stripeSubs->status == SubscriptionModel::STRIPE_TRIALING : '-';
                    if (isset($stripeSubs->status) && $stripeSubs->status == SubscriptionModel::STRIPE_TRIALING) {
                        $data['DaysDue'] = round(($stripeSubs->trial_end - time()) / 86400);
                    }
                } else {
                    $data['AmountPaid'] = 0;
                    $data['AmountDue'] = 0;
                }
                $data['PlanName'] = $plan ? $plan->PlanName : null;
                $data['BillingCountry'] = $subscription->companyAddressMapping->companyAddress->Country;
                $data['BillingDate'] = date('Y-m-d H:i:s', strtotime($subscription->PlanStartDate . ' UTC'));
                $data['Assets'] = $subscription->MaxAssets;
                $data['ContractsActive'] = getContracts($userClientLink->ClientId, [Contract::ACTIVE, Contract::CANCEL_REQUEST, Contract::ACCEPTED]);
                return $data;
            } else {
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * retrieve latest paid invoice
     */
    private function retrieveLatestInvoice($subs)
    {
        try {
            return  $this->stripe->invoices->retrieve(
                $subs->latest_invoice,
                []
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * retrieve upcoming invoice
     */
    private function retrieveUpcomingInvoice($subs)
    {
        try {
            return  $this->stripe->invoices->upcoming([
                'subscription' => $subs->SubscriptionStripeId
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // fetch invoice history from stripe
    // get list using customerid
    public function InvoiceHistory($req)
    {
        try {
            return Invoice::selectRaw('CreatedAt as BillingDate, Amount, InvoiceStripeId, InvoiceStatus as Status, InvoiceLink, InvoiceNumber')
                ->where(['ClientId' => auth('api')->user()->userClientLink->ClientId, 'InvoiceStatus' => Invoice::ACTIVE])
                ->orderBy('CreatedAt', 'desc')
                ->paginate($req->PerPage ? $req->PerPage : Invoice::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // fetch single invoice using invoice id from stripe
    public function getInvoice($req)
    {
        try {
            $user = auth('api')->user();
            $invoice = $this->stripe->invoices->retrieve(
                $req->InvoiceId,
                []
            );
            $chargesId = $invoice->payment_intent
                ? $this->stripe->paymentIntents
                ->retrieve($invoice->payment_intent, [])
                ->latest_charge
                : null;
            $paymentMethod = $chargesId
                ? $this->stripe->charges
                ->retrieve($chargesId, [])
                ->payment_method_details
                : null;
            $res = array();
            $res['Company'] = 'aithentic, Inc.';
            $res['AithenticAddressLine1'] = '11877 Douglas Road';
            $res['AithenticAddressLine2'] = 'Suite 102319';
            $res['AithenticAddressLine3'] = 'Alpharetta, GA 30005';
            $res['Country'] = 'United States';
            $res['AithenticEmail'] = __('message.payable_email');
            $res['CustomerAddress'] = $invoice->customer_address;
            $res['CustomerName'] = $user ? $user->FirstName . ' ' . $user->LastName : null;
            $res['ClientId'] = $user ? $user->userClientLink->ClientId : null;
            $res['CustomerCompany'] = $user ? $user->userClientLink->userCompany->CompanyName : null;
            $res['CustomerEmail'] = $invoice->customer_email;
            $res['InvoiceNumber'] = $invoice->number;
            $res['DueOn'] = $invoice->status_transitions->finalized_at;
            $res['BilledOn'] = $invoice->status_transitions->finalized_at;
            $res['PaidOn'] = $invoice->status_transitions->paid_at;
            $res['TotalAmount'] = ($invoice->total) / 100;
            $res['Plans'] = $invoice->lines->data;
            $res['SubTotal'] = $invoice->subtotal;
            $res['AmountDue'] = $invoice->amount_remaining / 100;
            $res['AmountPaid'] = $invoice->starting_balance < 0 ? ((($invoice->total - abs($invoice->starting_balance)) / 100) <= 0 ? $invoice->total / 100 : ($invoice->total - abs($invoice->starting_balance)) / 100) : $invoice->amount_paid;
            $res['Logo'] = getAithenticLogo();
            $res['CardBrand'] = $paymentMethod && $paymentMethod->card ? $paymentMethod->card->brand : null;
            $res['CardLastFourDigits'] = $paymentMethod && $paymentMethod->card ? $paymentMethod->card->last4 : null;

            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // create and download invoice
    public function downloadInvoice($data)
    {
        try {
            view()->share('data', $data);
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::setPaper([0, 0, 792.50, 612.00], 'landscape')->loadView('setting.stripe_invoice', $data);
            $pdf->save(storage_path('app/public/Invoices/' . 'Invoice_' . $data['InvoiceNumber'] . '.pdf'));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // update billing address
    public function updateBillingAddress($req)
    {
        try {
            $user = auth('api')->user();
            $subs = $user->userClientLink->subscription;
            if ($subs->BillingType != SubscriptionModel::FREEPLAN) {
                $customerId = $subs->CustomerStripeId;
                $this->updateCustomerAddress($req, $customerId);
            }
            $updateAddressDB = $this->updateBillingAddressDB($req, $subs->CompanyAddressId);
            updateUserRedis($user->UserId);
            return $updateAddressDB;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //update customer address in stripe
    public function updateCustomerAddress($req, $customerId)
    {
        try {
            return $this->stripe->customers->update($customerId, [
                'address' => [
                    'city' => $req->City,
                    'country' => $req->Country,
                    'line1' => $req->AddressLine1,
                    'line2' => $req->AddressLine2,
                    'postal_code' => $req->ZipCode,
                    'state' => $req->State
                ]
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //get all cards listing of current logged in user
    public function getCards()
    {
        try {
            $customerId = SubscriptionModel::where('ClientId', UserClientLink::where('UserId', auth('api')->user()->UserId)->first()->ClientId)->first()->CustomerStripeId;
            if ($customerId) {
                // fetch customer info default source
                $defaultCard = $this->stripe->customers->retrieve(
                    $customerId
                )->default_source;
                $allCards = $this->stripe->customers->allSources(
                    $customerId,
                    [
                        'object' => 'card'
                    ]
                )->data;

                $allBanks = $this->stripe->customers->allSources(
                    $customerId,
                    [
                        'object' => 'bank_account'
                    ]
                )->data;
                $allPaymentSources =  array_merge($allCards, $allBanks);

                foreach ($allPaymentSources as $card) {
                    if ($card->id === $defaultCard) {
                        $card->default = true;
                    } else {
                        $card->default = false;
                    }
                }

                return $allPaymentSources;
            }
            return [];
        } catch (\Exception $e) {
            \Log::channel('stripe')->error($e->getMessage());
            return [];
        }
    }

    //update customer payment card
    public function updatePaymentCard($req)
    {
        try {
            $customerId = SubscriptionModel::where('ClientId', UserClientLink::where('UserId', auth('api')->user()->UserId)->first()->ClientId)->first()->CustomerStripeId;
            $cardId = $this->stripe->customers->createSource($customerId, [ //create payment method from the new card
                'source' => $this->checkCardExists($customerId, $req->stripe_token, $this->stripe->tokens->retrieve(
                    $req->stripe_token,
                    []
                ))
            ])->id;
            if ($customerId) {
                if ($req->setDefault) { // if user ask to set default
                    $obj = $this->stripe->customers->update(
                        $customerId,
                        ['default_source' => $cardId]
                    );
                }
                if ($obj) { // in the end detach card
                    return $this->stripe->customers->deleteSource(
                        $customerId,
                        $req->CardId,
                        []
                    );
                }
            }
            return null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //add new card to the customer payments
    public function addCard($req)
    {
        try {
            $customerId = SubscriptionModel::where('ClientId', UserClientLink::where('UserId', auth('api')->user()->UserId)->first()->ClientId)->first()->CustomerStripeId;
            $card = $this->stripe->customers->createSource($customerId, [ //create payment method from the new card
                'source' => $this->checkCardExists($customerId, $req->stripe_token, $this->stripe->tokens->retrieve(
                    $req->stripe_token,
                    []
                ), $req->PaymentMethod)
            ])->id;
            // checkCardExists method set defaultCard variable if removed card was user's default method
            if (isset($this->defaultCard)) {
                $this->stripe->customers->update(
                    $customerId,
                    ['default_source' => $card]
                );
            }
            if ($req->PaymentMethod == BANK) {
                $verifyBank = $this->stripe->customers->verifySource(
                    $customerId,
                    $card,
                    ['amounts' => [32, 45]]
                );
            }
            return $card;
        } catch (\Exception $e) {
            throw new \Exception(__('message.' . $e->getMessage())); //NOSONAR
        }
    }

    //remove card from customer
    public function removeCard($req, $id)
    {
        try {
            $customerId = SubscriptionModel::where('ClientId', UserClientLink::where('UserId', auth('api')->user()->UserId)->first()->ClientId)->first()->CustomerStripeId;
            return $this->stripe->customers->deleteSource(
                $customerId,
                $id,
                []
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //update card to make in primary
    public function updateCard($id)
    {
        try {
            $customerId = fetchStripeCustomer(auth('api')->user()->userClientLink->ClientId);
            return $this->stripe->customers->update(
                $customerId,
                ['default_source' => $id]
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get subscription notification from subscription table
     */
    public function getSubscriptionNotification()
    {
        return SubscriptionModel::where('BillingType', '<>', SubscriptionModel::FREEPLAN)->where('ClientId', auth('api')->user()->userClientLink->ClientId)->first();
    }

    /**
     * create address in addressbook table
     */
    public function createAddress($req)
    {
        try {
            $address['City'] = $req->City;
            $address['State'] = $req->State;
            $address['Country'] = $req->Country;
            $address['StreetAddress1'] = $req->AddressLine1;
            $address['StreetAddress2'] = $req->AddressLine2;
            $address['Zip'] = $req->ZipCode;
            $address['UserId'] = auth('api')->user() ? auth('api')->user()->UserId : $req->UserId;
            return AddressBook::create($address);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * map address in companyaddress table
     */
    public function billingAddress($req)
    {
        try {
            $address = $this->createAddress($req);
            return CompanyAddress::create([
                'CompanyId' => auth('api')->user() ? auth('api')->user()->userClientLink->CompanyId : $req->CompanyId,
                'AddressBookId' => $address->AddressBookId,
                'ClientIdAddedBy' => auth('api')->user() ? auth('api')->user()->userClientLink->ClientId : $req->ClientId,
                'AddressTypeId' => 1, //Billing Id,
                'CreatedBy' => auth('api')->user() ? auth('api')->user()->UserId : $req->UserId,
                'UpdatedBy' => auth('api')->user() ? auth('api')->user()->UserId : $req->UserId,
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * update billing address in table
     */
    public function updateBillingAddressDB($req, $companyAddressId)
    {
        try {
            $addressId = CompanyAddress::find($companyAddressId)->AddressBookId;
            $address = $req->only('City', 'State', 'Country');
            $address['StreetAddress1'] = $req->AddressLine1;
            $address['StreetAddress2'] = $req->AddressLine2;
            $address['Zip'] = $req->ZipCode;
            return AddressBook::where('AddressBookId', $addressId)->update($address);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    //get tech, team member, partner, technology count

    public function getCancelCount($req)
    {
        try {
            $user = auth('api')->user();
            $companyId = $user->userClientLink->CompanyId;
            $subscription = $user->userClientLink->subscription;
            $clientId = $user->userClientLink->ClientId;
            $roleId = $user->userClientLink->userClient->RoleId;
            if ($subscription) {
                $contractsCount = \DB::table('v_Contracts_Report_2 as vc')
                    ->join('ContractType as ct', 'ct.TypeName', '=', 'vc.ContractType')
                    ->where(function ($q) use ($companyId) {
                        $q->where('CompanyIdFrom', $companyId)
                            ->orWhere('CompanyIdTo', $companyId);
                    })
                    ->where(function ($q) use ($roleId) {
                        $q->where('ct.ClientRoleIdFrom', $roleId)
                            ->orWhere('ClientRoleIdTo', $roleId);
                    })->count();
                $generatedContractCount = \DB::table('ContractDraft')->where('ClientIdFrom', $clientId)->where('ContractDraftStatus', '<>', Contract::DELETED)->count();

                return [
                    'TeamMember' => count(findTeamMembers($clientId)),
                    'Partner' => count(findPartners($clientId)),
                    'ContractsCount' => $contractsCount + $generatedContractCount,
                    'TechnologyCount' => getTechnologies($clientId, [ItemTech::NOT_REQUIRED, ItemTech::CANCELLED])->count(),
                ];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * pause current subscription at the end of current cycle
     */
    public function pauseSubscription($clientId, $startDate, $endDate, $subscriptionId)
    {
        try {
            if (Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $startDate)->toDateString() == Carbon::now('UTC')->toDateString()) {
                return cancelSubscription($subscriptionId)->status;
            }
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * restore current subscription at the end of current cycle
     */
    public function revertPausedSubscription($subscription) {
        try {
            return purchaseSubscription($subscription);
        } catch (\Stripe\Exception\CardException $e) {
            throw new \Stripe\Exception\CardException($e->getMessage());
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function fetchInvoice($customerStripeId = null) {
        try {
            $invoices = $this->stripe->invoices->all(['customer' => $customerStripeId ? $customerStripeId : auth('api')->user()->userClientLink->subscription->CustomerStripeId, 'limit' => 1, 'status' => 'open'])->data;
            return $invoices ? $invoices[0] : null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function createInvoice() {
        try {
            $subscription = auth('api')->user()->userClientLink->subscription;
            $customerStripeId = $subscription->CustomerStripeId;
            $openInvoice = $this->fetchInvoice($customerStripeId);
            if (!$openInvoice) {
                return $this->stripe->invoices->create(
                    [
                        'customer' => $customerStripeId,
                        'subscription' => $subscription->SubscriptionStripeId,
                        'auto_advance' => true
                    ]
                );
            } else {
                return $openInvoice;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    public function payInvoice($req) {
        try {
            if (!$req->has('CardId')) {
                if ($req->PaymentType != BANK) {
                    $card = $this->stripe->customers->createSource(
                        $req->CustomerStripeId,
                        [
                            'source' => $this->checkCardExists($req->CustomerStripeId, $req->stripe_token, $this->stripe->tokens->retrieve(
                                $req->stripe_token,
                                []
                            ), $req->PaymentType ?? 'Card')
                        ]
                    );
                } else {
                    $card = $this->stripe->customers->createSource(
                        $req->CustomerStripeId,
                        ['source' => $req->stripe_token]
                    );
                    $this->stripe->customers->verifySource(
                        $req->CustomerStripeId,
                        $card->id,
                        ['amounts' => [32, 45]]
                    );
                }
            }
            $cardId = $req->has('CardId') ? $req->CardId : $card->id;
            $this->stripe->customers->update(
                $req->CustomerStripeId,
                ['default_source' => $cardId]
            );
            return $this->stripe->invoices->pay($req->InvoiceId, ['source' => $cardId]);
        } catch (\Stripe\Exception\CardException $e) {
            PaymentError::dispatch(PAYMENT_FAILED, __('message.' . ($e->getError()->decline_code ?? $e->getError()->code)), auth('api')->user(), ADD, auth('api')->user()->UserId);
            throw new \Exception($e->getMessage()); //NOSONAR
        } catch (\Stripe\Exception\ApiErrorException $e) {
            if ($e->getError()->code == BANK_ACCOUNT_EXISTS) {
                PaymentError::dispatch(PAYMENT_FAILED, __('message.' . ($e->getError()->decline_code ?? $e->getError()->code)), auth('api')->user(), ADD, auth('api')->user()->UserId);
                throw new \Exception($e->getMessage()); //NOSONAR
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * webhook to update database
     * @SuppressWarnings("php:S134")
     */
    public function updateSubscriptionDatabase($req) { //NOSONAR
        try {
            $token = Str::random(60);
            if ($req->type === 'customer.subscription.created' || $req->type === 'customer.subscription.updated' || $req->type === 'customer.subscription.deleted') {
                if ($req->data['object']['status'] === Subscription::STRIPE_INCOMPLETE || $req->data['object']['status'] === Subscription::STRIPE_PAST_DUE) {
                    Subscription::where('SubscriptionStripeId', $req->data['object']['id'])->update(['SubscriptionStatus' => 'Inactive', 'StripeStatus' => $req->data['object']['status']]);
                    $subs = Subscription::where('SubscriptionStripeId', $req->data['object']['id'])->first();
                    if ($subs) {
                        SubscriptionLog::create($subs->toArray());
                    }
                } elseif ($req->data['object']['status'] === Subscription::STRIPE_INCOMPLETE_EXPIRED) {
                    Subscription::where('SubscriptionStripeId', $req->data['object']['id'])->update(['SubscriptionStatus' => 'Deleted', 'StripeStatus' => $req->data['object']['status']]);
                    $subs = Subscription::where('SubscriptionStripeId', $req->data['object']['id'])->first();
                    SubscriptionLog::create($subs->toArray());
                    if ($subs) {
                        $user = findOnlySubscriberForEveryClientRole($subs->ClientId);
                        UserInviteEmail::where(['Email' => $user->Email, 'MailType' => UserInviteEmail::PAYMENT])->update(['Status' => UserInviteEmail::DELETED]);
                        Mail::send(new MakePayment($user->Email, $user->RoleId, '$' . $req->data['object']['plan']['amount'], SUBSCRIPTION_FAILED, $token));
                        getHelperFunctions()->logEmailSent('MakePayment-updateSubscriptionDatabase', $user->Email, null);
                    }
                } elseif ($req->data['object']['status'] === Subscription::STRIPE_ACTIVE || $req->data['object']['status'] === Subscription::STRIPE_TRIALING) {
                    Subscription::where('SubscriptionStripeId', $req->data['object']['id'])->update(['SubscriptionStatus' => Subscription::ACTIVE, 'StripeStatus' => $req->data['object']['status'], 'SlotSubscriptionItemStripeId' => $req->data['object']['items']['data'][0]['id']]);
                    $subs = Subscription::where('SubscriptionStripeId', $req->data['object']['id'])->first();

                    if ($subs) {
                        $user = findOnlySubscriberForEveryClientRole($subs->ClientId);
                        $findActiveSubs = SubscriptionLog::where(['ClientId' => $subs->ClientId, 'SubscriptionStatus' => ACTIVE])
                            ->orderByDesc('CreatedAt')->first();
                        $planName = Plan::where('PlanId', $subs->PlanId)->first()->PlanName;
                        if ($findActiveSubs && ($findActiveSubs->MaxAssets != $subs->MaxAssets || $findActiveSubs->BillingType != $subs->BillingType || $findActiveSubs->PlanId != $subs->PlanId)) {
                            if (Plan::find($subs->PlanId)->PlanTypeId == COMMERCIAL) {
                                $this->createSubsAlert($subs->ClientId, COMMERCIAL_UPDATE, $subs->SubscriptionId, $subs->BillingType, $user->UserId, $subs->MaxAssets, $planName);
                            } else {
                                $this->createSubsAlert($subs->ClientId, UPDATE, $subs->SubscriptionId, $subs->BillingType, $user->UserId, $subs->MaxAssets, $planName);
                            }
                        } elseif (!$findActiveSubs) {
                            $this->createSubsAlert($subs->ClientId, CREATE, $subs->SubscriptionId, $subs->BillingType, $user->UserId, $subs->MaxAssets, $planName);
                            SystemAlert::dispatch($subs->ClientId, $user->UserId, 'Setup'); // 'Complete your account setup' alert message
                        }
                        SubscriptionLog::create($subs->toArray());
                        Client::where('ClientId', $subs->ClientId)->update(['ProfileComplete' => Client::COMPLETE, 'ClientStatus' => Client::ACTIVE]);
                        updateUserRedis($user->UserId);
                        ExportFiles::dispatch(PAYMENT_SUCCESS, $req->data['object']['status'], $user, 'Update', $user->UserId);
                    }
                } elseif ($req->data['object']['status'] === Subscription::STRIPE_CANCELLED) {
                    Subscription::where('SubscriptionStripeId', $req->data['object']['id'])->update(['SubscriptionStatus' => 'Deleted', 'StripeStatus' => $req->data['object']['status']]);
                    $subs = Subscription::where('SubscriptionStripeId', $req->data['object']['id'])->first();
                    if ($subs) {
                        SubscriptionLog::create($subs->toArray());
                        $user = findOnlySubscriberForEveryClientRole($subs->ClientId);
                    }
                }
            } elseif ($req->type === 'invoice.upcoming') {
                Subscription::where('SubscriptionStripeId', $req->data['object']['subscription'])->update(['NextBillingDate' => Carbon::createFromTimestampUTC($req->data['object']['next_payment_attempt'])->format('Y-m-d H:i:s')]);
                $subs = Subscription::where('SubscriptionStripeId', $req->data['object']['subscription'])->first();
                if ($subs) {
                    SubscriptionLog::create($subs->toArray());
                }
            } elseif ($req->type === 'invoice.created') {
                $subs = Subscription::where('SubscriptionStripeId', $req->data['object']['subscription'])->first();
                if ($subs) {
                    $invoice = Invoice::updateOrCreate(
                        [
                            'InvoiceStripeId' => $req->data['object']['id']
                        ],
                        [
                            'CustomerStripeId' => $req->data['object']['customer'],
                            'ClientId' => $subs->ClientId,
                            'SubscriptionId' => $subs->SubscriptionId,
                            'SubscriptionStripeId' => $subs->SubscriptionStripeId,
                            'Amount' => bcdiv($req->data['object']['amount_due'], "100", 2), // traditional division does not give float number
                            'InvoiceStatus' => Invoice::ACTIVE,
                            'InvoiceStripeStatus' => $req->data['object']['status'],
                            'InvoiceLink' => $req->data['object']['invoice_pdf'],
                            'InvoiceNumber' => $req->data['object']['number']
                        ]
                    );
                    InvoiceLog::create($invoice->toArray());
                }
            } elseif ($req->type === 'invoice.finalized' || $req->type === 'invoice.payment_failed' || $req->type === 'invoice.payment_succeeded' || $req->type === 'invoice.voided' || $req->type === 'invoice.marked_uncollectible') {
                $subs = Subscription::where('SubscriptionStripeId', $req->data['object']['subscription'])->first();
                if ($subs) {
                    if ($req->type === 'invoice.payment_succeeded') {
                        Client::where('ClientId', $subs->ClientId)->update(['ProfileComplete' => Client::COMPLETE]);
                        if ($req->data['object']['amount_due']) {
                            $toBeCharged = '$' . $req->data['object']['amount_due'] / 100;
                        } else {
                            $endingBalance = $req->data['object']['ending_balance'] / 100;
                            if ($endingBalance < 0) {
                                $toBeCharged = '-$' . str_replace('-', '', $endingBalance);
                            } else {
                                $toBeCharged = '$' . $endingBalance;
                            }
                        }
                        $user = findOnlySubscriberForEveryClientRole($subs->ClientId);
                        updateUserRedis($user->UserId);
                        UserInviteEmail::where(['Email' => $user->Email, 'MailType' => UserInviteEmail::PAYMENT])->update(['Status' => UserInviteEmail::DELETED]);
                        if (strpos($toBeCharged, '-') === false) {
                            Mail::send(new MakePayment($user->Email, $user->RoleId, $toBeCharged, PAYMENT_SUCCESS, $token));
                            getHelperFunctions()->logEmailSent('MakePayment-PAYMENT_SUCCESS', $user->Email, null);
                        } else {
                            Mail::send(new MakePayment($user->Email, $user->RoleId, str_replace('-', '', $toBeCharged), PAYMENT_CREDITED, $token));
                            getHelperFunctions()->logEmailSent('MakePayment-PAYMENT_CREDITED', $user->Email, null);
                        }
                    }
                    $subs = Subscription::where('CustomerStripeId', $req->data['object']['customer'])->first();
                    if ($req->type !== 'invoice.voided') {
                        $upcomingInvoice = $this->stripe->invoices->upcoming([
                            'customer' => $req->data['object']['customer'],
                            'subscription' => $req->data['object']['subscription'],
                        ]);
                        Subscription::where('SubscriptionStripeId', $req->data['object']['subscription'])->update(['NextBillingDate' => Carbon::createFromTimestampUTC($upcomingInvoice->next_payment_attempt)]);
                    }
                    Invoice::where('InvoiceStripeId', $req->data['object']['id'])->update(['InvoiceLink' => $req->data['object']['invoice_pdf'], 'InvoiceNumber' =>  $req->data['object']['number'], 'InvoiceStripeStatus' => $req->data['object']['status'], 'Amount' => $req->data['object']['amount_due'] ? $req->data['object']['amount_paid'] / 100 : $req->data['object']['ending_balance'] / 100]);
                    $invoice = Invoice::where('InvoiceStripeId', $req->data['object']['id'])->first();
                    InvoiceLog::create($invoice->toArray());
                }
            } elseif ($req->type === 'payment_intent.requires_action' || $req->type === 'setup_intent.requires_action') {
                $subs = Subscription::where('CustomerStripeId', $req->data['object']['customer'])->first();
                if ($subs) {
                    $user = findOnlySubscriberForEveryClientRole($subs->ClientId);
                    ExportFiles::dispatch(THREED_SECURE_URL, $req->data['object']['next_action']['use_stripe_sdk'], $user, ADD, $user->UserId);
                }

                //if only setup intent was setup
                if (array_key_exists('OTF', $req->data['object']['metadata'])) {
                    $user = findOnlySubscriberForEveryClientRole($req->data['object']['metadata']['clientId']);
                    ExportFiles::dispatch(THREED_SECURE_URL, $req->data['object']['next_action']['use_stripe_sdk'], $user, ADD, $user->UserId);
                }
            } elseif ($req->type === 'setup_intent.succeeded') {
                if (array_key_exists('OTF', $req->data['object']['metadata'])) {
                    $subObj = [
                        'customer' => $req->data['object']['customer'],
                        'items' => [
                            json_decode($req->data['object']['metadata']['items'], true)
                        ]
                    ];
                    $plan = json_decode($req->data['object']['metadata']['plan']);
                    if ($plan->Trial) {
                        array_push($subObj, ['trial_end' => strtotime("+ " . $plan->Trial . " days")]);
                    }
                    $reqObj = json_decode($req->data['object']['metadata']['req']);
                    $selectedPlan = Subscription::where('ClientId', $req->data['object']['metadata']['clientId'])->first();
                    $selectedPlanType = $selectedPlan ? Plan::find($selectedPlan->PlanId)->PlanTypeId : null;
                    if ($plan->PlanTypeId != COMMERCIAL  && $selectedPlanType == null && $selectedPlanType != COMMERCIAL) {
                        $res = $this->stripe->subscriptions->create($subObj);
                    } else {
                        $subObj = [
                            'items' => [
                                [
                                    'id' => $selectedPlan->BasicSubscriptionItemStripeId,
                                    'price' => json_decode($req->data['object']['metadata']['planSlot'])->PriceId
                                ]
                            ],
                            'billing_cycle_anchor' => 'now'
                        ];
                        $res = $this->stripe->subscriptions->update($selectedPlan->SubscriptionStripeId, $subObj);
                    }
                    $reqObj->ClientId = $req->data['object']['metadata']['clientId'];
                    $reqObj->PaymentType = 'Card';
                    $getSubInfo = $this->createPaymentInfo($res, null, $res->items->data[0]->id, $reqObj, $res->customer, $plan, json_decode($req->data['object']['metadata']['planSlot']), null, $req->data['object']['metadata']['clientId']);
                    if ($res->status == SubscriptionModel::STRIPE_ACTIVE || $res->status == SubscriptionModel::STRIPE_TRIALING) {
                        $getSubInfo['SubscriptionStatus'] = 'Active';
                        $getSubInfo['StripeStatus'] = $res->status;
                        $subs = SubscriptionModel::updateOrCreate(['SubscriptionId' => $getSubInfo['SubscriptionId']], $getSubInfo);
                        Client::where('ClientId', $req->data['object']['metadata']['clientId'])->update(['ProfileComplete' => Client::COMPLETE]);
                    } else {
                        $getSubInfo['SubscriptionStatus'] = 'Inactive';
                        $getSubInfo['StripeStatus'] = $res->status;
                        $subs = SubscriptionModel::updateOrCreate(['SubscriptionId' => $getSubInfo['SubscriptionId']], $getSubInfo);
                        SubscriptionLog::create($subs->toArray());
                    }
                }
            } elseif ($req->type === 'payment_intent.succeeded') {
                $chargesId = $req->data['object']['latest_charge'];
                $paymentMethodDetails = $this->stripe->charges->retrieve($chargesId, [])->payment_method_details;
                Subscription::where('CustomerStripeId', $req->data['object']['customer'])
                    ->update([
                        'PaymentMethod' => $paymentMethodDetails->type == 'ach_debit'
                            ? BANK
                            : CARD
                    ]);
            } elseif ($req->type === 'payment_intent.payment_failed') {
                $subs = Subscription::where('CustomerStripeId', $req->data['object']['customer'])->first();
                $user = findOnlySubscriberForEveryClientRole($subs->ClientId);
                updateUserRedis($user->UserId);
                /*
                    THREED_REQUIRED_ERROR(authentication_required) error is fired when user is redirected to 3d secure url
                    and we should not throw this error in web socket
                    as it breaks the flow
                */
                if ($subs && (array_key_exists('code', $req->data['object']['last_payment_error']) && $req->data['object']['last_payment_error']['code'] !== THREED_REQUIRED_ERROR) || (!array_key_exists('code', $req->data['object']['last_payment_error']))) {
                    $user = findOnlySubscriberForEveryClientRole($subs->ClientId);
                    $chargesId = $req->data['object']['latest_charge'];
                    $errorObj = $this->stripe->charges->retrieve($chargesId, []);
                    $paymentMethodType = $errorObj
                        ? $errorObj->payment_method_details->type
                        : null;

                    if ($errorObj) {
                        if ($paymentMethodType == 'ach_debit') {
                            $errorMessage = __('message.bank_' . $errorObj->failure_code);
                        } else {
                            $errorMessage = __('message.' . $errorObj->outcome->reason);
                        }
                    } else {
                        $errorMessage = __('message.' . $req->data['object']['last_payment_error']['message']);
                    }

                    ExportFiles::dispatch(
                        PAYMENT_FAILED,
                        $errorMessage,
                        $user,
                        ADD,
                        $user->UserId
                    );
                    UserInviteEmail::where(['Email' => $user->Email, 'MailType' => UserInviteEmail::PAYMENT])->update(['Status' => UserInviteEmail::DELETED]);
                    Mail::send(new MakePayment($user->Email, $user->RoleId, $errorObj ? '$' . $errorObj->amount / 100 : '$0', PAYMENT_FAILED, $token));
                }
            } elseif ($req->type === 'setup_intent.setup_failed') {
                $email = $this->stripe->customers->retrieve($req->data['object']['customer'])->email;
                if (array_key_exists('OTF', $req->data['object']['metadata'])) {
                    $user = UserModel::where('Email', $email)->first();
                    ExportFiles::dispatch(SETUP_FAILED, __('message.' . $req->data['object']['last_setup_error']['code'] . ''), $user, ADD, $user->UserId);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function getPlanDetails ()
    {
        try {
            $user = auth('api')->user();
            $subscription = $user->userClientLink->subscription;
            if ($subscription) {
                $planId = $subscription->PlanId;
                $plan = Plan::find($planId);
                $planDetails = new \stdClass();
                $slot = new \stdClass();
                $planSlotDetails = new \stdClass();

                $planDetails->planId = $plan->PlanId;
                $planDetails->planName = $plan->PlanName;
                $planDetails->period = $subscription->BillingType;
                $planDetails->content = $plan->Content;

                $slot->value = $subscription->MaxAssets;
                $slot->legend = 'assets';

                $planSlotDetails->PlanSlotId = null;
                $planSlotDetails->MaxAssets = $subscription->MaxAssets;
                $planSlotDetails->MonthlyPrice = $plan->MonthPrice;
                $planSlotDetails->AnnualPrice = $plan->YearPrice;
                $planSlotDetails->PlanId = $plan->PlanId;
                $planSlotDetails->Order = 1;
                $planSlotDetails->PlanSlotStatus = ACTIVE;
                $planSlotDetails->CreatedBy = $plan->CreatedBy;
                $planSlotDetails->UpdatedBy = $plan->UpdatedBy;
                $planSlotDetails->CreatedAt = $plan->CreatedAt;
                $planSlotDetails->UpdatedAt = $plan->UpdatedAt;

                $slot->otherDetail = $planSlotDetails;
                $planDetails->slotId = $slot;

                return $planDetails;
            }

            return null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
