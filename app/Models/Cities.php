<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cities extends Model
{
    protected $table = 'City';
    protected $fillable = ['CityId', 'CityName', 'StatesId'];
    protected $primaryKey = 'CityId';
    public $timestamps=false;

    public function state()
    {
        return $this->hasOne('App\Models\State', 'StatesId', 'StatesId');
    }
}
