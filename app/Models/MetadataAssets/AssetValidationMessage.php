<?php

namespace App\Models\MetadataAssets;

use Illuminate\Database\Eloquent\Model;

class AssetValidationMessage extends Model
{
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    /**
     * @var string
     */
    protected $table = 'AssetValidationMessage';

    /**
     * @var string
     */
    protected $primaryKey = 'AssetValidationMessageId';

    /**
     * @var array
     */
    protected $fillable = [
        'ColumnName', 'Message', 'Severity', 'CreatedBy', 'UpdatedBy'
    ];

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
    ];

    const WARNING = 'Warning';
    const ERROR = 'Error';
    const INFO = 'Info';

    public function assets()
    {
        return $this->belongsToMany(
            MetaDataAssetTemp::class,
            'MetaDataValidationMessageLink',
            'AssetValidationMessageId',
            'MetaDataAssetTempId'
        )->withTimestamps();
    }
}
