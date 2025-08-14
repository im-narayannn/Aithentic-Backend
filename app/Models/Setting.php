<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Setting extends Model
{
    use SoftDeletes;
    protected $table = 'Setting';
    protected $fillable = ['text', 'type'];
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const PRIVACY = 1;
    const TERMS = 0;
    const LIMIT_10 = 10;
    const FEATURED = 1;
    const ACTIVE = 'Active';
}
