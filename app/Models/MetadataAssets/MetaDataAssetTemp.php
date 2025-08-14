<?php

namespace App\Models\MetadataAssets;

use Illuminate\Database\Eloquent\Model;

class MetaDataAssetTemp extends Model
{
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    /**
     * @var string
     */
    protected $table = 'MetaDataAssetTemp';

    /**
     * @var string
     */
    protected $primaryKey = 'MetaDataAssetTempId';

    const STATUS_VALIDATED = 'Validated';
    const STATUS_VALIDATING = 'Validating';
    const STATUS_PENDING = 'Pending';
    const VALIDATION_STATUS_INVALID = 'Invalid';
    const VALIDATION_STATUS_VALIDATING = 'Validating';

    public function validationMessages()
    {
        return $this->belongsToMany(
            AssetValidationMessage::class,
            'MetaDataValidationMessageLink',
            'MetaDataAssetTempId',
            'AssetValidationMessageId'
        )->withTimestamps();
    }

    public function errors()
    {
        return $this->validationMessages();
    }

    public function scopeWithWarnings($query, $warningIds)
    {
        return $query->whereHas('errors', function ($q) use ($warningIds) {
            $q->where('AssetValidationMessage.Severity', 'Warning')
            ->whereIn('AssetValidationMessage.AssetValidationMessageId', $warningIds);
        });
    }

    public function scopeWithErrors($query, $errorIds)
    {
        return $query->whereHas('errors', function ($q) use ($errorIds) {
            $q->where('AssetValidationMessage.Severity', 'Error')
            ->whereIn('AssetValidationMessage.AssetValidationMessageId', $errorIds);
        });
    }

    public function scopeFilterByType($query, $filterType)
    {
        return match ($filterType) {
            'withErrors' => $query->whereHas('errors', fn($q) => $q->where('Severity', 'Error')),

            'withWarnings' => $query
                ->whereHas('errors', fn($q) => $q->where('Severity', 'Warning')),

            'readyToImport' => $query->whereDoesntHave('errors'),

            default => $query,
        };
    }
}
