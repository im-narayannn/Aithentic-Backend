<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserRoleLink extends Model
{
    use SoftDeletes;

    protected $table = 'UserRoleLink';

    protected $fillable = ['UserId','RoleId'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const Team_Member = 2;

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];

    public function teamMember()
    {
        return $this->hasMany('App\Models\User\User','UserId','UserId')->where('UserType',2);
    }

    public function admin()
    {
        return $this->hasOne('App\Models\User\User','UserId','UserId');
    }
    public function userRole()
    {
        return $this->hasOne('App\Models\User\UserRole','UserRoleId','RoleId');
    }

    /**
     * get module having write permission
     */
    public function userModulePermission() {
        return $this->hasMany('App\Models\Permission\ClientUserModulePermission', 'UserRoleId', 'RoleId');
    }
}
