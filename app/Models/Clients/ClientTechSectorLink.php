<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientTechSectorLink extends Model
{
    use SoftDeletes;
    protected $fillable = ['TechSectorID','ClientID'];
}
