<?php

namespace App\Models\Contract;

use Illuminate\Database\Eloquent\Model;

class ContractEmailCC extends Model
{
    /**
     * @var string
     */
    protected $table = 'ContractEmailCC';

    /**
     * @var array
     */
    protected $guarded = [];

    /**
     * @var string
     */
    protected $primaryKey = 'ContractEmailCCId';
}