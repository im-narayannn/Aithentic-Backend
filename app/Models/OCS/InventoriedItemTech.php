<?php

namespace App\Models\OCS;

use Illuminate\Database\Eloquent\Model;

class InventoriedItemTech extends Model
{
    protected $connection= 'mysql_ocs';

    protected $table = 'hardware';
    protected $primaryKey = 'ID';
    protected $gaurded = [];
}
