<?php

namespace App\Models\OCS;

use Illuminate\Database\Eloquent\Model;

class UninventoriedItemTech extends Model
{
    protected $connection= 'mysql_ocs';

    protected $table = 'netmap';
    protected $primaryKey = 'ID';
    protected $gaurded = [];
}
