<?php

namespace App\Models\CMS;

use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $table = 'Page';
    protected $primaryKey = 'PageId';
    protected $fillable = ['PageName', 'PageDescription', 'PageStatus'];


    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const INACTIVE = 'Inactive';
    const PAGE_COUNT_10 = 10;

public function PageSectionLink()
 {
    // dd($this->PageId);
    return $this->hasMany(PageSection::class, 'PageId', 'PageId');

 }

}
