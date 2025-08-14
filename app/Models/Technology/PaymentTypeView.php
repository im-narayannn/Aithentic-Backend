<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class PaymentTypeView extends Model
{
    protected $table = 'v_CostTypePaymentTypeLink';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
}