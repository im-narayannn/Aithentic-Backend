<?php

namespace App\Models\CMS;

use Illuminate\Database\Eloquent\Model;

class Section extends Model
{
    protected $table = 'Section';
    protected $primaryKey = 'SectionId';
    protected $fillable = ['SectionName', 'SectionDescription' ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const INACTIVE = 'Inactive';
}
