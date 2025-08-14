<?php

namespace App\Models\Address;

use Illuminate\Database\Eloquent\Model;

class IPSubnet extends Model {
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    protected $table = 'IPSubnet';
    protected $primaryKey = 'SubnetId';
    
    protected $fillable = [
        'Subnet',
        'ClientId',
        'Status',
        'CreatedBy',
        'CreatedAt',
        'UpdatedBy',
        'UpdatedAt',
        'DeletedBy',
    ];

    protected $hidden = [
        'timestamp',
        'CreatedAt',
        'CreatedBy',
        'UpdatedAt',
        'UpdatedBy',
        'DeletedAt',
        'DeletedBy'
    ];
}
