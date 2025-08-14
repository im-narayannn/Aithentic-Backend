<?php

namespace App\Models\Brand;

use App\Models\Company\CompanyAddress;
use Illuminate\Database\Eloquent\Model;


class ClientBrandAddress extends Model
{
    /**
     * @var array
     */
    protected $guarded = [];

    /**
     * @var string
     */
    protected $table = 'ClientBrandAddress';

    /**
     * @var string
     */
    protected $primaryKey = 'ClientBrandAddressId';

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


    const PAGE_COUNT = 6;
    /**
     * @var array
     */
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    public function companyaddress()
    {
        return $this->belongsTo(CompanyAddress::class,'CompanyAddressId');
    }


}
