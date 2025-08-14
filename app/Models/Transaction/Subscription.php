<?php

namespace App\Models\Transaction;

use Aithentic\Account\Models\Request\SuspendRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subscription extends Model
{
    protected $fillable = [
        'PlanId',
        'PlanSlotId',
        'MaxAssets',
        'ClientId',
        'BillingType',
        'Price',
        'CurrencyId',
        'SubscriptionStripeId',
        'BasicSubscriptionItemStripeId',
        'SlotSubscriptionItemStripeId',
        'ExchangeRate',
        'TrialEndingDate',
        'PlanStartDate',
        'NextBillingDate',
        'PlanEndDate',
        'CustomerStripeId',
        'CompanyAddressId',
        'StripeStatus',
        'SubscriptionStatus',
        'PaymentMethod'
    ];
    protected $table = 'Subscription';
    protected $primaryKey = 'SubscriptionId';

    const FREEPLAN = 'Basic Free';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const CANCELED = 'canceled';
    const INCOMPLETE = 'incomplete';
    const BASICASSETS = 20;
    const STRIPE_ACTIVE = 'active';
    const STRIPE_TRIALING = 'trialing';
    const STRIPE_INCOMPLETE = 'incomplete';
    const INVOICE_PAID = 'paid';
    const INVOICE_OPEN = 'open';
    const STRIPE_INCOMPLETE_EXPIRED = 'incomplete_expired';
    const FREE_TYPE = 'Basic Free';
    const STRIPE_CANCELLED = 'canceled';
    const STRIPE_PAST_DUE = 'past_due';
    const ACTIVE = 'Active';
    const INACTIVE = 'Inactive';
    const DELETED = 'Deleted';


    public function companyAddressMapping() {
        return $this->hasOne('App\Models\Company\CompanyAddress', 'CompanyAddressId', 'CompanyAddressId');
    }

    public function plan() {
        return $this->hasOne('App\Models\Transaction\Plan', 'PlanId', 'PlanId');
    }

    public function planSlot() {
        return $this->hasOne('App\Models\Transaction\PlanSlot', 'PlanSlotId', 'PlanSlotId');
    }

    public function suspendRequest() {
        return $this->hasMany(SuspendRequest::class, 'SubscriptionId' , 'SubscriptionId');
    }
}
