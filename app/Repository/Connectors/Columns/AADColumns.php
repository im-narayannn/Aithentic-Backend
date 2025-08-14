<?php

namespace App\Repository\Connectors\Columns;

use Illuminate\Support\Facades\DB;

/**
 * Class AADColumns
 *
 * Provides column definitions used for selecting or mapping asset and device data
 * across multiple tables in the AAD connector module.
 */
class AADColumns
{
    /**
     * Returns a list of selected columns for assets including derived fields via CASE statements.
     *
     * @return array
     */
    public static function getSelectedAssetColumns(): array
    {
        return [
            'c.client_id',
            'c.item_tech_id',
            'c.worker_id',
            'c.full_tag',
            'c.tag_id',
            'c.inventory',
            'c.snmp',
            'c.metrics',
            'c.name as clientName',
            'h.discovery_tag',
            'h.name as hostName',
            'h.tag',
            'h.uuid',
            'h.discovery_source',
            'h.host_updated_at',
            'h.host_created_at',
            DB::raw('a1.model'),
            DB::raw('a1.manufacturer as Manufacturer'),
            DB::raw('a1.`current_user` as currentuser'),
            DB::raw('a1.local_ip as Local_Ip'),
            DB::raw('a1.os as OS'),
            DB::raw('a1.serial'),
            DB::raw('a1.windows_version'),
        ];
    }

    /**
     * Returns a flat list of aliases used for searching or filtering asset data.
     *
     * @return array
     */
    public static function getSelectedAssetSearchedColumns(): array
    {
        return [
            'client_id',
            'item_tech_id',
            'worker_id',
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
        ];
    }

    /**
     * Returns selected columns for software-related asset queries.
     *
     * @return array
     */
    public static function getSelectedSoftwareColumns(): array
    {
        return [
            'SipAadClients.client_id',
            'SipAadClients.item_tech_id',
            'SipAadClients.worker_id',
            'SipAadClients.inventory',
            'SipAadClients.metrics',
            'SipAadClients.name as clientName',
            'SipAadClients.snmp',
            'SipAadClients.tag_id',
            'SipAadHosts.discovery_tag',
            'SipAadHosts.uuid',
            'SipAadHosts.name as hostName',
            'SipAadHosts.tag',
            'SipAadHosts.discovery_source',
            'SipAadSoftware_Attributes.vendor_name',
            'SipAadSoftware_Attributes.product_name',
            'SipAadSoftware_Attributes.version_number',
            'SipAadSoftware_Attributes.location',
            'SipAadSoftware_Attributes.installed_date',
        ];
    }

    /**
     * Maps BIOS-related keys to standardized column names.
     *
     * @return array
     */
    public static function biosMappingColumns(): array
    {
        return [
            'SMANUFACTURER'   => 'manufacturer',
            'SMODEL'          => 'model',
            'SSN'             => 'serialnumber',
            'TYPE'            => 'type',
            'BMANUFACTURER'   => 'bios-manufacturer',
            'BVERSION'        => 'bios-smbiosversion',
            'BDATE'           => 'bios-releasedate',
            'ASSETTAG'        => 'bios-assettag',
            'MMANUFACTURER'   => 'motherboard-manufacturer',
            'MMODEL'          => 'motherboard-product',
            'MSN'             => 'motherboard-serialnumber',
            'UpdatedAt'       => 'bios-updatedat',
        ];
    }

    /**
     * Maps disk-related keys to standardized column names.
     *
     * @return array
     */
    public static function diskMappingColumns(): array
    {
        return [
            'LETTER'       => 'disk-letter',
            'FILESYSTEM'   => 'systemdisk-filesystem',
            'TYPE'         => 'type',
            'FREE'         => 'systemdisk-freespace_gb',
            'NUMFILES'     => 'systemdisk-files',
            'TOTAL'        => 'disk-totalspace_gb',
            'VOLUMN'       => 'systemdisk-totalspace_gb',
            'CREATEDATE'   => 'systemdisk-createdate',
            'UpdatedAt'    => 'updatedat',
        ];
    }

    /**
     * Maps processor-related keys to standardized column names.
     *
     * @return array
     */
    public static function processorMappingColumns(): array
    {
        return [
            'MANUFACTURER'           => 'cpu-manufacturer',
            'SERIALNUMBER'           => 'cpu-serialnumber',
            'TYPE'                   => 'type',
            'SPEED'                  => 'cpu-speed',
            'CORES'                  => 'cpu-cores',
            'L2CACHESIZE'            => 'cpu',
            'CPUARCH'                => 'cpu-architecture',
            'DATA_WIDTH'             => 'cpu',
            'CURRENT_ADDRESS_WIDTH'  => 'cpu',
            'LOGICAL_CPUS'           => 'cpu-logicalprocessors',
            'VOLTAGE'                => 'cpu-voltage',
            'CURRENT_SPEED'          => 'cpu-currentspeed',
            'SOCKET'                 => 'cpu-socket',
            'UpdatedAt'              => 'bios-updatedat',
        ];
    }

    /**
     * Maps storage-related keys to standardized column names.
     *
     * @return array
     */
    public static function storageMappingColumns(): array
    {
        return [
            'MANUFACTURER'   => 'storage-manufacturer',
            'MODEL'          => 'storage-model',
            'SERIALNUMBER'   => 'storage-serialnumber',
            'TYPE'           => 'type',
            'DISKSIZE'       => 'storage-size_gb',
            'INTERFACE'      => 'storage-interface',
            'FIRMWARE'       => 'storage-firmware',
            'NAME'           => 'storage-name',
            'DESCRIPTION'    => 'storage-description',
            'UpdatedAt'      => 'bios-updatedat',
        ];
    }

    /**
     * Returns selected columns for device-related queries.
     *
     * @return array
     */
    public static function getDeviceSeletcedColumns(): array
    {
        return [
            'SipAadClients.client_id',
            'SipAadClients.item_tech_id',
            'SipAadClients.worker_id',
            'SipAadClients.full_tag',
            'SipAadClients.tag_id',
            'SipAadClients.inventory',
            'SipAadClients.snmp',
            'SipAadClients.metrics',
            'SipAadClients.name as clientName',
            'SipAadHosts.discovery_tag',
            'SipAadHosts.name as hostName',
            'SipAadHosts.tag',
            'SipAadHosts.uuid',
            'SipAadHosts.is_ignored',
            'SipAadHosts.discovery_source',
            'SipAadHosts.host_updated_at',
            'SipAadHosts.host_created_at',
            'SipAadDevices.kind',
            'SipAadDevices.name as deviceName',
            'SipAadDevices.network_id',
            'SipAadDevices.product_id'
        ];
    }
    public static function getSmartAssetSelectedColumns(): array {
        return [
            'ma.ItemTechId',
            'it.ClientId',
            'b.BrandName as Brand',
            'it.AssetId',
            'bpm.ProductId',
            'sah.tag as Tag',
            DB::raw("MAX(CASE WHEN tc.AttributeName = 'Computer/Host Name' THEN ita.TechAttributeValue END) AS HostName"),
            DB::raw("MAX(CASE WHEN tc.AttributeName = 'Serial Number' THEN ita.TechAttributeValue END) AS SerialNumber"),
            DB::raw("MAX(CASE WHEN tc.AttributeName = 'Mac Address' THEN ita.TechAttributeValue END) AS MacAddress"),
            DB::raw("MAX(CASE WHEN tc.AttributeName = 'Product Version' THEN ita.TechAttributeValue END) AS ProductVersion"),
        ];
    }
    public static function getSmartAssetSearchColumns(): array {
        return [
            "ItemTechId",
            "ClientId",
            "Brand",
            "AssetId",
            "ProductId",
            "Tag",
            "HostName",
            "SerialNumber",
            "MacAddress",
            "ProductVersion"
        ];
    }

    public static function getCVESoftwareDataColumns(int $softwareDataSourceId): array {
        return [
            'ma.ItemTechId',
            'it.AssetId as AssetId',
            'sasa.vendor_name as PUBLISHER',
            'sasa.product_name as SOFTWARE_NAME',
            'sasa.version_number as VERSION',
            'sc.cve_id as CVE',
            'sc.cvss_score as CVSS',
            'sc.cve_url as LINK',
            DB::raw("GROUP_CONCAT(DISTINCT sah.host_id) as HARDWARE_ID"),
            DB::raw("GROUP_CONCAT(DISTINCT sasa.entity_id) as SoftwareId"),
            DB::raw("{$softwareDataSourceId} as DataSourceId")
        ];
    }

    public static function getCVESoftwareDataSerachColumns(): array {
        return [
            'AssetId',
            'SOFTWARE_NAME',
            'VERSION',
        ];
    }

    public static function getCVESoftwareDataSortColumns(): array {
        return [
            'ItemTechId',
            'AssetId',
            'PUBLISHER',
            'SOFTWARE_NAME',
            'VERSION',
            'CVE',
            'CVSS',
            'LINK'
        ];
    }

    public static function getCVEComputerDataColumns(): array {
        return [
            'ma.ItemTechId',
            'it.AssetId as AssetId',
            'sasa.vendor_name as PUBLISHER',
            'sasa.product_name as SOFTWARE_NAME',
            'sasa.version_number as VERSION',
            'sc.cve_id as CVE',
            'sc.cvss_score as CVSS',
            'sc.cve_url as LINK',
            'sah.name as HARDWARE_NAME',
            DB::raw("GROUP_CONCAT(DISTINCT sah.host_id) as HARDWARE_ID"),
            DB::raw("GROUP_CONCAT(DISTINCT sasa.software_attr_id) as SoftwareId"),
        ];
    }

    public static function getCVEComputerDataSearchColumns(): array {
        return [
            'AssetId',
            'VERSION',
            "HARDWARE_NAME"
        ];
    }

    public static function getCVEComputerDataSortColumns(): array {
        return [
            'AssetId',
            'PUBLISHER',
            'SOFTWARE_NAME',
            'VERSION',
            'CVE',
            'CVSS',
            'LINK',
            "HARDWARE_NAME"
        ];
    }

    public static function getUnmatchableAssetColumns(): array {
        return [
            "Brand",
            "ProductDescription",
            "MacAddress",
            "IPAddress",
        ];
    }

    public static function extractDropDownFilters($req)
    {
        return [
            'Tag' => $req->OCSTags,
            'Subnet' => $req->OCSSubnet,
            'MacAddress' => $req->OCSMacAddress,
            'IPAddress' => $req->OCSIPAddress,
            'Brand' => $req->OCSBrand
        ];
    }
}
