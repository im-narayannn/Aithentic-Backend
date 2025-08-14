<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class TechTypeTechAttributeLink extends Model
{
    protected $table = 'TechTypeTechAttributeLink';
    protected $primaryKey = 'TechTypeTechAttributeLinkId';

    //TechAttribute data
    public function techAttribute() {
        return $this->hasOne('App\Models\Technology\TechAttributes', 'TechAttributesId', 'TechAttributeId');
    }
}
