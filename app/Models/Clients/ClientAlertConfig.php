<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;

class ClientAlertConfig extends Model
{
    /**
     * @var string
     */
    protected $table = 'ClientAlertConfig';

    /**
     * @var string
     */
    protected $primaryKey = 'ClientAlertConfigId';

    /**
     * @var string[]
     */
    protected $fillable = [
        'ClientId',
        'DaysContractEnd',
        'DaysAlertAuditInterval',
        'DaysAlertAuditWarning',
        'DaysChangeNotification',
        'EmailAlert',
        'EmailBusiness',
        'EmailPingAlert',
        'AuditDate',
        'AssetLimitNotification'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    /**
     * @var string[]
     */
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];
}
