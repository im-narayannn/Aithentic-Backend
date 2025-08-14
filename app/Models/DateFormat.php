<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DateFormat extends Model
{
    protected $table = 'DateFormat';
    protected $fillable = ['Format'];
    protected $primaryKey = 'DateFormatId';
    const M_D_Y = 'm/d/Y';
    const D_M_Y = 'd/m/Y';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
}
