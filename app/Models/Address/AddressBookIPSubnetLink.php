<?php

namespace App\Models\Address;

use Illuminate\Database\Eloquent\Model;

class AddressBookIPSubnetLink extends Model {
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    protected $table = 'AddressBookIPSubnetLink';
    protected $primaryKey = 'Id';

    protected $fillable = [
        'AddressBookId',
        'SubnetId',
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

    public function subnet() {
        return $this->belongsTo(
            'App\Models\Address\IPSubnet',
            'SubnetId',
            'SubnetId'
        )->where('Status', '=', 'Active');
    }
}
