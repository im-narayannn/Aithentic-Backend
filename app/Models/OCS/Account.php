<?php

namespace App\Models\OCS;

use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    protected $connection= 'mysql_ocs';

    protected $table = 'accountinfo';
    protected $primaryKey = 'ID';
    protected $gaurded = [];
}
