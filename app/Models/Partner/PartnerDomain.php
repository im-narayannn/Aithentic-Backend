<?php

namespace App\Models\Partner;

use Illuminate\Database\Eloquent\Model;

class PartnerDomain extends Model
{
    /**
     * @var string
     */
    protected $table= 'PartnerDomain';

    /**
     * @var array
     */
    protected $guarded = [];

    /**
     * @var string
     */
    protected $primaryKey = 'PartnerDomainId';

    /**
     * const defined
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * const defined
     */
    const UPDATED_AT = 'UpdatedAt';
}
