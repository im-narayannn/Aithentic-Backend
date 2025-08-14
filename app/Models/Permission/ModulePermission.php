<?php

namespace App\Models\Permission;

use Illuminate\Database\Eloquent\Model;

class ModulePermission extends Model
{
    /**
     * @var string
     */
    protected $table= 'ModulePermission';

    /**
     * @var array
     */
    protected $fillable = ['PermissionName', 'PermissionStatus'];

    /**
     * @var string
     */
    protected $primaryKey = 'ModulePermissionId';

    /**
     * const defined
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * const defined
     */
    const UPDATED_AT = 'UpdatedAt';

    /**
     * get modules
     */
    public function modules() {
        return $this->hasOne('App\Models\Permission\Module', 'ModuleId', 'ModuleId');
    }
}
