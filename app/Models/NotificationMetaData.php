<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationMetaData extends Model
{
    // use SoftDeletes;
    protected $table = 'NotificationMetadata';
    protected $fillable = ['NotificationMetadataID', 'NotificationName', 'NotificationValue', 'NotificationUom', '	NotificationStatus'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const PAGE_COUNT_10 = 10;
    const CONTRACT_END_DAYS = "ContractEndDays";
    const CHANGE_NOTIFICATION = "ChangeNotification";
    const AUDIT_WARNING = "AuditWarning";
    const AUDIT_INTERVAL = "AuditInterval";


    protected $hidden = ['timestamp'];
}
