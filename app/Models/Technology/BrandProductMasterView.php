<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class BrandProductMasterView extends Model
{
    protected $table = 'v_BrandProductMaster';
    const ADMIN = 1;
    const ACTIVE = 'Active';
    const DELETED = 'Deleted';
    const PAGE_COUNT = 20;

    /**
     * Get the indexable data array for the model.
     *
     * @return array
     */
    public function toSearchableArray()
    {
        return $this->toArray();
    }
}
