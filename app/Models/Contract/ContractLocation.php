<?php

namespace App\Models\Contract;

use Illuminate\Database\Eloquent\Model;

class ContractLocation extends Model
{
    protected $table = 'ContractLocation';
    protected $primaryKey = 'ContractLocationId';

    protected $fillable = ['ContractId', 'LocationTypeId', 'ContractLocationStatus','CreatedBy', 'UpdatedBy'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    const IS_DELETED = 'Deleted';

    public function contracts()
    {
        return $this->belongsTo(Contract::class, 'ContractId', 'ContractId')->where('ContractStatusId' ,8 );
    }
}
