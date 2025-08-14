<?php

namespace App\Models\Transaction;

use Illuminate\Database\Eloquent\Model;

class InvoiceLog extends Model
{
    protected $fillable = ['InvoiceId', 'InvoiceStripeId', 'CustomerStripeId', 'ClientId', 'SubscriptionId', 'SubscriptionStripeId', 'Amount', 'InvoiceStatus', 'InvoiceStripeStatus', 'InvoiceLink', 'InvoiceNumber'];
    protected $table = 'InvoiceLog';
    protected $primaryKey = 'InvoiceLogId';

    const ACTIVE = 'Active';
    const INACTIVE = 'Inactive';
    const DELETED = 'Deleted';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
}
