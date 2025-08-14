<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class PaymentPeriod extends Model
{
    protected $table = 'PaymentPeriod';
    protected $primaryKey = 'PaymentPeriodId';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
    const ONCE = 1;
    const MONTHLY = 2;
    const ANNUALLY = 3;
    const QUATERLY = 4;
    const ATTRIBUTE = 'Payment Period';
}
