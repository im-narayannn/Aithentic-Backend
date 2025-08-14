<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RolePermission extends Model
{
    //
    use SoftDeletes;

    protected $table = 'RolePermission';

    protected $fillable = ['UserRoleID', 'FunctionId','Access'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];
    
    public function function()
    {
        return $this->hasOne('App\Models\Functions','FunctionId','FunctionId');
    }
}
