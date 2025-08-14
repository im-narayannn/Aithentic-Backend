<?php

namespace App\Models\Contract;

use Illuminate\Database\Eloquent\Model;

class ContractSuspend extends Model
{
    protected $table = 'ContractSuspend';
    protected $primaryKey = 'ContractSuspendId';

    protected $fillable = ['ContractId', 'StartDate', 'EndDate', 'ContractDescription', 'UpdatedBy', 'CreatedBy', 'UpdatedBy'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
}
