<?php

namespace App\Models\Partner;

use Illuminate\Database\Eloquent\Model;

class PartnerCompanyAddress extends Model
{
    /**
     * @var array
     */
    protected $guarded = [];
    
    /**
     * @var string
     */
    protected $table = 'PartnerCompanyAddress';

    /**
     * @var string
     */
    protected $primaryKey = 'PartnerCompanyAddressId';

    /**
     * @var array
     */
    protected $casts = [
        'CreatedAt' => 'datetime:Y-m-d H:i:s'
    ];

    /**
     * @var string
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * @var string
     */
    const UPDATED_AT = 'UpdatedAt';

    /**
     * @var array
     */
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

}
