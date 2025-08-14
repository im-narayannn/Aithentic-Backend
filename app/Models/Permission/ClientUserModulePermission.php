<?php

namespace App\Models\Permission;

use Illuminate\Database\Eloquent\Model;

class ClientUserModulePermission extends Model
{
    /**
     * @var string
     */
    protected $table= 'ClientUserModulePermission';

    /**
     * @var array
     */
    protected $guarded = [];

    /**
     * @var string
     */
    protected $primaryKey = 'ClientUserModulePermissionId';

    /**
     * const defined
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * const defined
     */
    const UPDATED_AT = 'UpdatedAt';

    /**
     * const defined
     */
    const ACTION = 'Action';

    /**
     * const defined
     */
    const DISABLE = 'Disable';

    /**
     * const defined
     */
    const HIDE = 'Hide';
    const TECHHNOLOGY = 114;
    const PARTNER = 117;

    /**
     * get module permission
     */
    public function modulepermission() {
        return $this->hasMany('App\Models\Permission\ModulePermission', 'ModulePermissionId', 'ModulePermissionId');
    }
}
