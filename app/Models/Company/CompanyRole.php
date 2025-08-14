<?php

namespace App\Models\Company;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompanyRole extends Model
{
    protected $table = 'CompanyRole';
    protected $fillable = ['CompanyId', 'RoleId', 'ClientIdAddedBy','CompanyRoleStatus'];
    protected $primaryKey = 'CompanyRoleId';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const ACTIVE = 'Active';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    public function role() {
        return $this->hasOne('App\Models\Clients\ClientRole', 'ClientRoleId', 'RoleId');
    }
}
