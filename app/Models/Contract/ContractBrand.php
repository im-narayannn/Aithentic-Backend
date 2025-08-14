<?php

namespace App\Models\Contract;

use DateTime;
use Illuminate\Database\Eloquent\Model;

class ContractBrand extends Model
{
    protected $table = 'ContractBrand';
    protected $primaryKey = 'ContractBrandId';

    protected $fillable = ['BrandId', 'ContractId', 'ContractBrandStatus','CreatedBy', 'UpdatedBy'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
}
