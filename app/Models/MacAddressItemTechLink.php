<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MacAddressItemTechLink extends Model {

    protected $table = 'MacAddressItemTechLink';
    protected $primaryKey = 'MacAddressItemTechLinkId';
    public $timestamps = false;
    
    protected $fillable = [
        'ClientId',
        'ItemTechId',
        'MacAddressId',
        'Status',
        'CreatedBy',
        'UpdatedBy',
        'UpdatedAt',
        'CreatedAt'
    ];
}
