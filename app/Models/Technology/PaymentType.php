<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class PaymentType extends Model
{
    protected $table = 'PaymentType';
    protected $primaryKey = 'PaymentTypeId';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
    const ATTRIBUTE = 'Payment type';
}
