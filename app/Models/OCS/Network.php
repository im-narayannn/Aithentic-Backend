<?php

namespace App\Models\OCS;

use Illuminate\Database\Eloquent\Model;

class Network extends Model
{
    protected $connection= 'mysql_ocs';

    protected $table = 'network';
    protected $primaryKey = 'ID';
    protected $gaurded = [];
}
