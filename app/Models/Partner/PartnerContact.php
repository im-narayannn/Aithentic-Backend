<?php

namespace App\Models\Partner;

use Illuminate\Database\Eloquent\Model;

class PartnerContact extends Model
{
    /**
     * @var array
     */
    protected $guarded = [];
    
    /**
     * @var string
     */
    protected $table = 'PartnerContact';

    /**
     * @var string
     */
    protected $primaryKey = 'PartnerContactId';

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

    /**
     * @var array
     */
    protected $appends = [
        'contactlocation'
    ];

    /**
     * get contact location
     */
    public function getContactlocationAttribute()
    {
        $locations = PartnerContactLocation::where(['PartnerContactId' => $this->PartnerContactId, 'Status' => 'Active'])->get();
        if(count($locations) == 1 && $locations[0]->LocationTypeId == 0) {
            return array('AllLocation' => true, 'LocationTypeId' => []);
        } else {
            return array('AllLocation' => false, 'LocationTypeId' => $locations);
        }
    }

}
