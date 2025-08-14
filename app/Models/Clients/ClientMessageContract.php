<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;

class ClientMessageContract extends Model
{
    protected $table = 'ClientMessageContract';

    protected $primaryKey = 'ClientMessageContractId';

    protected $guarded = [];

    const CREATED_AT = 'CreatedAt';

    const UPDATED_AT = 'UpdatedAt';

}
