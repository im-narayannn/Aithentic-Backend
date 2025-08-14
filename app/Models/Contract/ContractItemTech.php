<?php

namespace App\Models\Contract;

use Illuminate\Database\Eloquent\Model;

class ContractItemTech extends Model
{
    protected $table = 'ContractItemTech';
    protected $primaryKey = 'ContractItemTechId';

    protected $fillable = ['ContractId', 'ItemTechId', 'ContractItemTechStatus','CreatedBy', 'UpdatedBy'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED = 'Deleted';
    const INACTIVE = 'Inactive';
    const ACTIVE = 'Active';
    const CONTRACTITEM_ACTIVE_STATUS = 'Active';
    const PENDING_INACTIVE = 'Pending Inactive';

    public function contract() {
        return $this->hasOne('App\Models\Contract\Contract', 'ContractId', 'ContractId');
    }
}
