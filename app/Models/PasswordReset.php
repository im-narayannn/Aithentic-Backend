<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PasswordReset extends Model
{
    public static $pascalAttributes = true;
    protected $table = 'PasswordReset';
    protected $fillable = ['Email', 'Token'];
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = null;

    public static function getdata($token)
    {
        return PasswordReset::where('token', $token)->first();
    }
}
