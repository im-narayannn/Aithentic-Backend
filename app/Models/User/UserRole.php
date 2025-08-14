<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Database\Factories\UserRoleFactory;

class UserRole extends Model
{
    use HasFactory;

    protected $table = 'UserRole';

    protected $fillable = ['UserId','Name'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED = 'Deleted';
    const ADMIN = 1;
    const ASSET_MANAGER = 2;
    const ASSET_USER = 3;
    const ENDUSERSUBSCRIBER = 4;
    const MANUADMIN = 5;
    const MANU_PRODUCT_MANAGER= 6;
    const MANU_COMMUNICATION_MANAGER = 7;
    const MANUSUBSCRIBER = 8;
    const MANU_ACCOUNT_MANAGER = 9;
    const SUPPLIERADMIN = 10;
    const SUPPLIERSUBSCRIBER = 11;
    const SUPPORTADMIN = 12;
    const SUPPORTSUBSCRIBER = 13;
    const SUPPORTMANAGER = 14;
    const SUPPORT_ACCOUNT_MANAGER = 15;
    const SUPPORT_ASSET_MANAGER = 16;
    const AITHENTIC_ADMIN = 17;
    const END_ACCOUNT_MANAGER = 57;
    const SUPPLIER_ACCOUNT_MANAGER = 58;
    const SMARTCREATOR = 'Smart Creator';


    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        // 'DeletedAt'
    ];

    public function userRoleLink()
    {
        return $this->hasMany('App\Models\User\UserRoleLink','RoleId','UserRoleId');
    }
    public function user()
    {
        return $this->belongsToMany('App\Models\User\User', 'UserRoleLink', 'RoleId', 'UserId');
    }

    protected static function newFactory() {
        return new UserRoleFactory();
    }


}
