<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class CostType extends Model
{
    protected $table = 'CostType';
    protected $primaryKey = 'CostTypeId';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
    const OPENENDED = 4;
    const PURCHASED = 1;
    const RENTED = 2;
    const FIXEDLENGTH = 3;
}