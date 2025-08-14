<?php

namespace App\Models\Brand;

use App\Models\Company\CompanyDomain;
use Illuminate\Database\Eloquent\Model;

class ClientBrandDomain extends Model
{

    /**
     * @var string
     */
    protected $table = 'ClientBrandDomain';

    /**
     * @var string
     */
    protected $primaryKey = 'ClientBrandDomainId';

    /**
     * @var array
     */
    protected $guarded = [];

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

    public function companydomains()
    {
        return $this->belongsTo(CompanyDomain::class,'CompanyDomainId');
    }
}
