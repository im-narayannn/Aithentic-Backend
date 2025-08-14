<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MatchedAssetsModel extends Model {

    protected $table = 'MatchedAssets';
    protected $primaryKey = 'MatchedAssetsId';
    public $timestamps = false;
    
    protected $fillable = [
        'MatchedAssetsId',
        'ClientId',
        'ItemTechId',
        'EntityId',
        'DataSourceId',
        'MatchedMethod',
        'MatchType',
        'MatchedAssetsStatus',
        'DeletedAt',
        'CreatedBy',
        'UpdatedBy',
        'CreatedAt',
        'UpdatedAt'
    ];
}
