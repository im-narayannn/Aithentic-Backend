<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemTechMacSourceLink extends Model {

    protected $table = 'ItemTechMacSourceLink';
    protected $primaryKey = 'ItemTechMacSourceLinkId';
    public $timestamps = false;

    protected $fillable = [
        'DataSourceId',
        'MacAddressItemTechLinkId',
        'Status',
        'CreatedBy',
        'UpdatedBy',
        'UpdatedAt',
        'CreatedAt'
    ];

}

