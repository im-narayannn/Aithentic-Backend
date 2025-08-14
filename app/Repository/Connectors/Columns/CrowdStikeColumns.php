<?php

namespace App\Repository\Connectors\Columns;

use Illuminate\Support\Facades\DB;

/**
 * Class CrowdStikeColumns
 *
 * Provides column definitions used for selecting or mapping asset and device data
 * across multiple tables in the AAD connector module.
 */
class CrowdStikeColumns
{
    public static function getCrowdStrikeAssetListingColumns(): array {
        return [
            DB::raw('clientId as client_id'),
            DB::raw('itemTechId as item_tech_id'),
            DB::raw('workerId as worker_id'),
            DB::raw('bios_manufacturer as bios_manufacturer'),
            DB::raw('hostname as hostName'),
            DB::raw('local_ip as Local_Ip'),
            DB::raw('os_version as windows_version'),
            DB::raw('serial_number as serial'),
            DB::raw('system_manufacturer as Manufacturer'),
            DB::raw('system_product_name as model'),
            DB::raw('os_product_name as OS'),
            DB::raw('chassis_type_desc as chassis_type'),
            DB::raw('device_id'),
        ];
    }

    public static function getCrowdStrikeSearchableColumns(): array {
        return [
            "bios_manufacturer",
            "hostName",
            "Local_Ip",
            "windows_version",
            "serial",
            "model",
            "OS",
            "Manufacturer",
            "chassis_type",
            "device_id"
        ];
    }

    public static function getCrowdStrikeHardwareColumns(): array {
        return [
            "clientId",
            "device_id",
            "bios_manufacturer",
            "bios_version",
            "build_number",
            "external_ip",
            "instance_id",
            "service_provider",
            "hostname",
            "last_login_timestamp",
            "last_login_user",
            "local_ip",
            "os_version",
            "os_build",
            "product_type_desc",
            "serial_number",
            "system_manufacturer",
            "system_product_name",
            "os_product_name",
            "chassis_type_desc",
            "kernel_version",
        ];
    }
}
