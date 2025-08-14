<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ClientDeptLink extends Model
{
    use SoftDeletes, HasFactory;
    protected $table = 'ClientDeptLink';
    protected $primaryKey = 'ClientDeptLinkId';
    protected $fillable = ['DepartmentId', 'CostCenter', 'ClientId', 'DeletedAt'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];

    public function clientDepartment()
    {
        return $this->hasOne('App\Models\Department', 'DepartmentId', 'DepartmentId');
    }
}
