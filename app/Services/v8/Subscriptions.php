<?php

namespace App\Services\v8;
use App\Models\Transaction\Subscription;


class Subscriptions
{
    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var string
     */
    protected $premission = 'Read';

    /**
     * @var string
     */
    protected $message = '';

    /**
     * This used to return suspend user previous subscription
     *
     * @return object
     */
    public function index()
    {
        try {
            $this->response = Subscription::with('plan')->where('SubscriptionId', auth('api')->user()->userClientLink->subscription->SubscriptionId)->first();
            $this->permission = (auth('api')->user()->role->userRole->UserRoleName == 'Subscriber') ? 'Read/Write' : $this->permission;
            return (object) [
            'success' => true,
            'accountType' => auth('api')->user()->role->userRole->UserRoleName,
            'permission' => $this->permission,
            'agreementWith' => 'aithentic',
            'partnerType' => null,
            'technology' => $this->response->MaxAssets,
            'billingType' => $this->response->BillingType,
            'planStartDate' => $this->response->PlanStartDate,
            'nextBillingDate' => $this->response->NextBillingDate
            ];
        } catch (\Exception $e) {
            return (object) [ 'success' => false, 'exception' => $e];
        }
    }
}
