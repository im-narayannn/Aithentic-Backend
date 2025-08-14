<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class TechCost extends Model
{
    protected $table = 'TechCost';
    protected $primaryKey = 'TechCostId';

    protected $fillable = [
        'ClientId',
        'BatchId',
        'CostTypeId',
        'PaymentTypeId',
        'PaymentPeriodId',
        'PurchaseOrderNo',
        'FirstPaymentDate',
        'LastPaymentDate',
        'BudgetPaymentValue',
        'LastActualPaymentValue',
        'ActualPaymentCurrencyID',
        'BudgetCurrencyID',
        'RenewalDate',
        'PaymentPartnerId',
        'Status'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
    const INACTIVE = 'Inactive';
    const OPENENDED = 4;

    /**
     * Get related techCostItemTechLink to techCost table.
     */
    public function techCostItemTechLink()
    {
        return $this->hasOne(
            'App\Models\Technology\TechCostItemTechLink',
            'TechCostId'
        );
    }

    /**
     * Get client config.
     */
    public function clientAlertConfig()
    {
        return $this->belongsTo(
            'App\Models\Clients\ClientAlertConfig',
            'ClientId',
            'ClientId'
        );
    }

    /**
     * Get userClientLink.
     */
    public function userClientLink()
    {
        return $this->belongsTo(
            'App\Models\User\UserClientLink',
            'ClientId',
            'ClientId'
        );
    }
}
