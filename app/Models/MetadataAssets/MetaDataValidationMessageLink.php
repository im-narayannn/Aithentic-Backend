<?php

namespace App\Models\MetadataAssets;

use Illuminate\Database\Eloquent\Model;

class MetaDataValidationMessageLink extends Model
{
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    /**
     * @var string
     */
    protected $table = 'MetaDataValidationMessageLink';

    /**
     * @var string
     */
    protected $primaryKey = 'MetaDataValidationMessageLinkId';

    /**
     * @var array
     */
    protected $fillable = [
        'MetaDataAssetTempId', 'AssetValidationMessageId', 'CreatedBy', 'UpdatedBy'
    ];

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
    ];
}
