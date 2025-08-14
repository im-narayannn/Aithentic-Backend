<?php

namespace App\Repository\Connectors\Columns;

use Illuminate\Support\Facades\DB;

/**
 * Class TaniumColumns
 *
 * Provides column definitions used for selecting or mapping asset and device data
 * across multiple tables in the AAD connector module.
 */
class TaniumColumns
{
    public static function getTaniumSelectedColumns(): array {
        return [
            'sta.Id as Id',
            'sta.AssetId as TaniumAssetId',
            'sta.ComputerId as computerId',
            'sta.ComputerName as HostName',
            'sta.IpAddress as IPAddress',
            'sta.SerialNumber',
            'sta.ItemTechId as itemTechId',
            'it.assetId as assetId',
            'sta.City',
            'sta.Email',
            'sta.LastSeenAt as LastSeen',
            'sta.Department',
            'sta.country',
            'sta.UserName',
            'sta.PhoneNumber',
            'SNA.MacAddress as MacAddress',
            'sta.OperatingSystem as OSName',
            'sta.DomainName as Domain'
        ];
    }
}
