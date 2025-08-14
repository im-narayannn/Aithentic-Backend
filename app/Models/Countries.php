<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Countries extends Model
{
    protected $table = 'Country';
    protected $fillable = ['CountryId', 'CountryName', 'Phonecode', 'Sortname'];
    protected $primaryKey = 'CountryId';

    public $timestamps = false;
}
