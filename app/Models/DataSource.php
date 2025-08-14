<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DataSource extends Model
{
    protected $table = 'DataSource';

    protected $primaryKey = 'DataSourceId';

    public $timestamps = false;

    protected $fillable = [
        'SourceName',
        'SourcePath',
        'Status',
        'CreatedBy',
        'UpdatedBy',
        'CreatedAt',
        'UpdatedAt',
    ];

    const CREATED_AT = 'CreatedAt';

    const UPDATED_AT = 'UpdatedAt';

    // Define constants for DataSource names
    const SOFTWARE_DATASOURCE_NAME = 'SIP_AAD_Software';

    const HARDWARE_DATASOURCE_NAME = 'Sip_Aad_Hardware';

    const TANIUM_HARDWARE_DATASOURCE_NAME = 'Sip_Tanium_Hardware';

    const M365_DATASOURCE_NAME = 'SIP_M365';

    const SERVICENOW_HARDWARE_DATASOURCE_NAME = 'SIP_SNOW_Computer';

    const SERVICENOW_SOFTWARE_DATASOURCE_NAME = 'SIP_SNOW_Software';

    const SENTINELONE_DATASOURCE_NAME = 'SIP_SentinelOne_Agent';

    const SENTINELONE_SOFTWARE_DATASOURCE_NAME = 'SIP_SentinelOne_Software';
}
