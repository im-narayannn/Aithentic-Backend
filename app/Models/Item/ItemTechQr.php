<?php

namespace App\Models\Item;

use Illuminate\Database\Eloquent\Model;

class ItemTechQr extends Model
{
    /**
     * @var string
     */
    protected $table = 'ItemTechQRCode';

    /**
     * @var string
     */
    protected $primaryKey = 'ItemTechQRCodeId';

    /**
     * @var array
     */
    protected $guarded = [];

    /**
     * @const timestamp
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * @const timestamp
     */
    const UPDATED_AT = 'UpdatedAt';

    /**
     * @const timestamp
     */
    const DELETED_AT = 'DeletedAt';
}
