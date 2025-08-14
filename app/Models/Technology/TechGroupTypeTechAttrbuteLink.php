<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class TechGroupTypeTechAttrbuteLink extends Model
{
    protected $table = 'TechGroup_TypeTechAttributeLink';
    protected $primaryKey = 'TechGroup_TypeTechAttributeLinkId';

    //TechAttribute data
    public function techAttribute() {
        return $this->hasOne('App\Models\Technology\TechAttributes', 'TechAttributesId', 'TechAttributeId');
    }
}
