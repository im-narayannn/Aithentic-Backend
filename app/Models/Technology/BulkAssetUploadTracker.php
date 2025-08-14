<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class BulkAssetUploadTracker extends Model {

    protected $table = 'BulkAssetUploadTracker';
    protected $primaryKey = 'BulkAssetUploadTrackerId';

    public $timestamps = false;

    protected $fillable = [
        'ClientId',
        'BatchUUID',
        'TotalRecords',
        'Status',
        'FailureReasons',
        'UpdatedBy',
        'CreatedBy'
    ];
}
