<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientRole extends Model
{
    use SoftDeletes;

    protected $table = 'ClientRole';

    protected $fillable = ['ClientRoleName', 'Descripition'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const ADMIN = 5;
    const MANUFACTURER = 2;
    const SUPPLIER = 3;
    const SUPPORTPARTNER = 4;
    const ENDUSER = 1;

    protected $hidden = [
        'CreatedAt', 'UpdatedAt', 'DeletedAt',
    ];

    public function partner()
    {
        return $this->hasMany('App\Models\Partner', 'ClientRoleId', 'ClientRoleId');
    }
}
