<?php

namespace App\Models\Partner;

use App\Models\Clients\ClientRole;
use Illuminate\Database\Eloquent\Model;

class Partner extends Model
{
    protected $fillable = ['CompanyId', 'ClientId', 'RoleId', 'CompanyDomainId', 'CompanyAddressId', 'Status'];
    protected $table = 'Partner';
    protected $primaryKey = 'PartnerId';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const ACTIVE = 'Active';
    const INACTIVE = 'Inactive';
    const MANUFACTURER = 2;
    const SUPPLIER = 3;
    const SUPPORTPARTNER = 4;
    const DELETED = 'Deleted';

    protected $casts = [
        'CreatedAt' => 'datetime:Y-m-d H:i:s'
    ];

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    /**
     * @var array
     */
    protected $appends = [
        'rolename'
    ];

    /**
     * get role name of current created partner
     */
    public function getRolenameAttribute() {
        $role = ClientRole::where('ClientRoleId', $this->RoleId)->first();
        return $role ? $role->ClientRoleName : null;
    }
}
