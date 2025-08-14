<?php

namespace App\Models\Alerts;

use Illuminate\Database\Eloquent\Model;

class SourceType extends Model
{
    /**
     * @var string
     */
    protected $table = 'AlertSourceType';

    /**
     * @var string
     */
    protected $primaryKey = 'AlertSourceTypeId';

    /**
     * @var string[]
     */
    protected $fillable = [
        'SourceDef',
        'SourceDesc',
        'SourceTypeStatus'
    ];

    /**
     * @var string[]
     */
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    /**
     * @const int
     */
    const INACTIVE = 2;

    /**
     * @const int
     */
    const ACTIVE = 1;

    /**
     * @const int
     */
    const DELETED = 3;

    /**
     * @const int
     */
    const MESSAGE = 11;


    /**
     * @const string
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * @const string
     */
    const UPDATED_AT = 'UpdatedAt';

    /**
     * @const int
     */
    const CONTRACT_CANCEL_REQUEST = 28;
}
