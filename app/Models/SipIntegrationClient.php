<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SipIntegrationClient extends Model
{
    protected $primaryKey = 'IntegrationClientId';
    protected $table = 'SipIntegrationClient';
    protected $guarded = [];
    protected $connection = 'mysql_sip';
    public $timestamps = false;
}
