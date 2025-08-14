<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefreshToken extends Model
{
    protected $table = 'RefreshTokens';

    protected $fillable = ['UserId', 'Token', 'DeviceId', 'Status'];

}
