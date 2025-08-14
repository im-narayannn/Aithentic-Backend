<?php

namespace App\Models\CMS;

use Illuminate\Database\Eloquent\Model;

class ContextPage extends Model
{
    protected $table = 'ContextPage';
    protected $primaryKey = 'ContextPageId';
    protected $fillable = ['PageSectionLinkId', 'ContextContent', 'ContextPageStatus', 'ClientId'];


    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const INACTIVE = 'Inactive';
    const PAGE_COUNT_10 = 10;
    const PUBLISH = 'Published';
}
