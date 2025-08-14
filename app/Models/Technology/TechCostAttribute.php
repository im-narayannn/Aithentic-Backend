<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class TechCostAttribute extends Model
{
    protected $table = 'TechCostAttribute';
    protected $primaryKey = 'TechCostAttributeId';
    protected $fillable = [
        'ClientId',
        'TechCostId',
        'CostTypeAttributeId',
        'CostTypeAttributeValue',
        'Status'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
    const INACTIVE = 'Inactive';
}
