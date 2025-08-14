<?php

namespace App\Models\Transaction;

use Aithentic\Account\Models\Request\SuspendRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SubscriptionLog extends Model
{
    protected $fillable = [
        'SubscriptionId',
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
        'SubscriptionStatus',
        'StripeStatus'
    ];
    protected $table = 'SubscriptionLog';
    protected $primaryKey = 'SubscriptionLogId';

    const FREEPLAN = 'Basic Free';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const BASICASSETS = 20;
}
