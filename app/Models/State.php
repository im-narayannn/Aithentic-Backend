<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class State extends Model
{
    protected $table = 'States';
    protected $fillable = ['StatesId', 'StateName', 'CountryId'];
    protected $primaryKey = 'StatesId';
    public $timestamps=false;

    public function country()
    {
        return $this->hasOne('App\Models\Countries', 'CountryId', 'CountryId');
    }
}
