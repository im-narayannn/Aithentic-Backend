<?php

namespace App\Models\Permission;

use Illuminate\Database\Eloquent\Model;

class Module extends Model
{
    /**
     * @var string
     */
    protected $table= 'Module';

    /**
     * @var array
     */
    protected $guarded = [];

    /**
     * @var string
     */
    protected $primaryKey = 'ModuleId';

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
    const ALERT_AND_NOTIFICATIONS = 'Alerts-And-Notifications';
}
