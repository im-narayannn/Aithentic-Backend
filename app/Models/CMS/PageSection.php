<?php

namespace App\Models\CMS;

use Illuminate\Database\Eloquent\Model;

class PageSection extends Model
{
    protected $table = 'PageSectionLink';
    protected $primaryKey = 'PageSectionLinkId';
    protected $fillable = ['PageId', 'SectionId'];


    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const INACTIVE = 'Inactive';

    public function SectionLink()
 {
    // dd($this->PageId);
    return $this->hasOne(Section::class, 'SectionId', 'SectionId');

 }
}
