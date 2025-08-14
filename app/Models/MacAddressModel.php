<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MacAddressModel extends Model {

    protected $table = 'MacAddress';
    protected $primaryKey = 'MacAddressId';
    public $timestamps = false;
    
    protected $fillable = [
        'MacAddress',
        'Type',
        'Status',
        'CreatedBy',
        'UpdatedBy',
        'UpdatedAt',
        'CreatedAt'
    ];
    const PHYSCIAL_MAC = "Physical";
    const VIRTUAL_MAC = "Virtual";
}
