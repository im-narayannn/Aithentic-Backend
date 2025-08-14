<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class ItemTechAttributes extends Model
{
    protected $table = 'ItemTechAttributes';
    protected $fillable = [
        'AttributeId',
        'ItemTechId',
        'TechAttributeValue',
        'UnitOfMeasure'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
}
