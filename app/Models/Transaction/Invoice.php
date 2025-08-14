<?php

namespace App\Models\Transaction;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $fillable = ['InvoiceStripeId', 'CustomerStripeId', 'ClientId', 'SubscriptionId', 'SubscriptionStripeId', 'Amount', 'InvoiceStatus', 'InvoiceStripeStatus', 'InvoiceLink', 'InvoiceNumber'];
    protected $table = 'Invoice';
    protected $primaryKey = 'InvoiceId';

    const ACTIVE = 'Active';
    const INACTIVE = 'Inactive';
    const DELETED = 'Deleted';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
}
