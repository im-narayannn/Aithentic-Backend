<?php

namespace App\Models\Location;

use Illuminate\Database\Eloquent\Model;

class LocationHierarchy extends Model {
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    protected $table = 'LocationHierarchy';
    protected $primaryKey = 'LocationHierarchyId';

    protected $fillable = [
        'AddressBookParentId',
        'AddressBookChildId',
        'ClientId',
        'Status',
        'CreatedBy',
        'CreatedAt',
        'UpdatedBy',
        'UpdatedAt'
    ];
}
