<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class CostTypeAttribute extends Model
{
    protected $table = 'CostTypeAttribute';
    protected $primaryKey = 'CostTypeAttributeId';

    const COST_CENTER = 1;
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
    const INACTIVE = 'Inactive';
    const ACTIVE = 'Active';
}
