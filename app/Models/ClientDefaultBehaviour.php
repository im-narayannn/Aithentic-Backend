<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientDefaultBehaviour extends Model
{
    protected $table = 'ClientDefaultBehaviour';
    protected $fillable = ['ClientId',
        'AutomaticDiscoveredAssets',
        'MostLikelyProduct',
        'ItemAssignedId',
        'AddressBookId',
        'DepartmentId',
        'CreatedBy',
        'UpdatedBy'
    ];
    protected $primaryKey = 'Id';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    /**
     * @var string[]
     */
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];
}
