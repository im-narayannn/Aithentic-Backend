<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class ItemTechHierarchy extends Model
{
    /**
     * @var string
     */
    protected $table = 'ItemTechHierarchy';

    protected $fillable = [
        'ClientId',
        'ItemTechChildId',
        'ItemTechParentId',
        'ItemTechHierarchyStatus',
        'CreatedBy',
        'UpdatedBy',
        'CreatedAt',
        'UpdatedAt'
    ];

    /**
     * @var string
     */
    protected $primaryKey = 'ItemTechHierarchyId';

    /**
     * @var const
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * @var const
     */
    const UPDATED_AT = 'UpdatedAt';

}
