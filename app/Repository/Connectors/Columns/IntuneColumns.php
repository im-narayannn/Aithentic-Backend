<?php

namespace App\Repository\Connectors\Columns;

use Illuminate\Support\Facades\DB;

/**
 * Class IntuneColumns
 *
 * Provides column definitions used for selecting or mapping asset and device data
 * across multiple tables in the AAD connector module.
 */
class IntuneColumns
{
    public static function getIntuneSelectedColumns(): array {
        return [
            "a.manufacturer as Manufacturer",
            "a.operating_system as OS",
            DB::raw("NULL as clientName"),
            "a.client_id as client_id",
            "a.user_display_name as currentuser",
            DB::raw("NULL as discovery_source"),
            DB::raw("NULL as discovery_tag"),
            DB::raw("NULL as full_tag"),
            "a.device_name as hostName",
            DB::raw("NULL as host_created_at"),
            "a.last_sync_date_time as host_updated_at",
            DB::raw("NULL as inventory"),
            "a.item_tech_id as item_tech_id",
            DB::raw("NULL as local_ip"),
            DB::raw("NULL as metrics"),
            "a.model as model",
            "a.serial_number as serial",
            DB::raw("NULL as snmp"),
            DB::raw("NULL as tag"),
            DB::raw("NULL as tag_id"),
            DB::raw("NULL as uuid"),
            "a.os_version as windows_version",
            "a.worker_id as worker_id",
            "a.device_id"
        ];
    }

    public static function getIntuneSearchableColumns(): array {
        return [
            'full_tag',
            'tag_id',
            'inventory',
            'snmp',
            'metrics',
            'clientName',
            'discovery_tag',
            'hostName',
            'tag',
            'uuid',
            'discovery_source',
            'host_updated_at',
            'host_created_at',
            'model',
            'Manufacturer',
            'currentuser',
            'Local_Ip',
            'OS',
            'serial',
            'windows_version',
            'device_id'
        ];
    }

    public static function getIntuneHardwareSelectedColumns(): array {
        return [
            'a.client_id',
            'a.worker_id AS WorkerId',
            'a.id',
            'a.device_id',
            'a.device_name',
            'a.operating_system',
            'a.os_version',
            'a.physical_memory_in_bytes as storage-size_gb',
            'a.total_storage_space_in_bytes as disk-totalspace_gb',
            'a.device_registration_state',
            'a.wifi_mac_address',
        ];
    }

    public static function getIntuneSoftwareSelectedColumns(): array {
        return [
            'a.device_id',
            'SipIntuneDetectedApp.detected_app_id as uuid',
            'a.client_id',
            'a.brand_product_id',
            'a.worker_id',
            'a.item_tech_id',
            'SipIntuneDetectedApp.display_name as product_name',
            'SipIntuneDetectedApp.platform',
            DB::raw("
                CASE
                    WHEN SipIntuneDetectedApp.publisher LIKE 'CN=%' THEN
                        SUBSTRING_INDEX(SUBSTRING(SipIntuneDetectedApp.publisher, 4), ',', 1)
                    ELSE
                        SipIntuneDetectedApp.publisher
                    END AS vendor_name
                "),
            'SipIntuneDetectedApp.version as version_number',
        ];
    }

    public static function getIntuneSoftwareSearchableColumns(): array {
        return [
            'SipIntuneDetectedApp.detected_app_id',
            'SipIntuneDetectedApp.display_name',
            'SipIntuneDetectedApp.publisher',
            'SipIntuneDetectedApp.version',
        ];
    }
    public static function getIntuneSoftwareSortColumns(): array {
        return [
            'SipIntuneDetectedApp.detected_app_id as uuid',
            'SipIntuneDetectedApp.display_name as product_name',
            'SipIntuneDetectedApp.publisher as vendor_name',
            'SipIntuneDetectedApp.version as version_number',
        ];
    }
}
