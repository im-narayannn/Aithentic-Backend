<?php

namespace App\Models\Contract;

use Illuminate\Database\Eloquent\Model;

class ContractLog extends Model
{
    /**
     * @var string
     */
    protected $table = 'ContractLog';

    /**
     * @var string 
     */ 
    protected $primaryKey = 'Id';

    /**
     * @var array
     */
    protected $guarded = ['CompanyIdTo', 'CompanyIdFrom', 'IsDynamic'];

    /**
     * @var string
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * @var string
     */
    const UPDATED_AT = 'UpdatedAt';
}
