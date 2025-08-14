<?php

namespace App\Models\MetadataAssets;

use Illuminate\Database\Eloquent\Model;

class MetaDataAssetCreation extends Model
{
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    /**
     * @var string
     */
    protected $table = 'MetaDataAssetCreation';

    /**
     * @var string
     */
    protected $primaryKey = 'MetaDataAssetCreationId';

    /**
     * @var array
     */
    protected $fillable = [
        'ClientId','RequestCount','Data', 'RequestRefId', 'QueuePriority','Validated','UpdatedBy','CreatedBy','Response','MetaDataAssetCreationStatus','ImportedRecordCount', 'FailedRecordCount', 'Checksum', 'FileId', 'FileKey', 'UploadId'
    ];

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
    ];

    const STATUS_DRAFT = 'Draft';
    const STATUS_IN_PROCESS = 'InProcess';
    const STATUS_PUBLISHED = 'Published';
    const STATUS_PENDING = 'Pending';
    const STATUS_UPLOADED = 'Uploaded';
    const STATUS_VALIDATED = 'Validated';
    const STATUS_VALIDATING = 'Validating';
    const STATUS_CANCELLED = 'Cancelled';
    const STATUS_DISCARDED = 'Discarded';
}
