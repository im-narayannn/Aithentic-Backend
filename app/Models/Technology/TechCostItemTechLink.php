<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class TechCostItemTechLink extends Model
{
    protected $table = 'TechCostItemTechLink';
    protected $primaryKey = 'TechCostItemTechLinkId';

    protected $fillable = [
        'ClientId',
        'ItemTechId',
        'TechCostId',
        'Status'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
    const INACTIVE = 'Inactive';

    /**
     * Get related ItemTech from ItemTech table.
     */
    public function itemTech()
    {
        return $this->belongsTo(
            'App\Models\Technology\ItemTech',
            'ItemTechId'
        );
    }
}
