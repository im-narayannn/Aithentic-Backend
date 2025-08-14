<?php

namespace App\Models\Partner;

use Illuminate\Database\Eloquent\Model;

class PartnerContactLocation extends Model
{
    /**
     * @var string
     */
    protected $table= 'PartnerContactLocation';

    /**
     * @var array
     */
    protected $guarded = [];

    /**
     * @var string
     */
    protected $primaryKey = 'PartnerContactLocationId';

    /**
     * const defined
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * const defined
     */
    const UPDATED_AT = 'UpdatedAt';

    /**
     * const defined
     */
    const IS_DELETED = 'Deleted';

    /**
     * find all active partners
     */
    public function activePartners() {
        return $this->hasMany('App\Models\Partner\Partner', 'PartnerId', 'PartnerId')->where('Status', '<>', 'Deleted');
    }
}
