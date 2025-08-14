<?php

namespace App\Repository\Connectors\Columns;

use Illuminate\Support\Facades\DB;

/**
 * Class SentinelOneColumns
 *
 * Provides centralized definitions for column selections used in ServiceNow-related database queries.
 */
final class SentinelOneColumns
{
    /**
     * Get the columns selected for the ServiceNow Asset Listing query.
     *
     * @return array<string> List of selected column names with aliases.
     */
    public static function getSentinelOneAssetListingSelectedColumns(): array
    {
        return [
            'SipSentinelOneAgent.computer_name as ComputerName',
            'SipSentinelOneAgent.external_ip as ExternalIP',
            'SipSentinelOneAgent.os_name as OSName',
            'SipSentinelOneAgent.os_type as OSType',
            'SipSentinelOneAgent.serial_number as SerialNumber',
            'SipSentinelOneAgent.uuid as UUID',
            'SipSentinelOneAgent.last_successful_scan_date as LastSuccessfulScanDate',
            'SipSentinelNetworkInterface.physical as Physical',
            'SipSentinelOneAgent.agent_id as AgentId',
            'SipSentinelOneAgent.item_tech_id as ItemTechId',
            DB::raw('CAST(SipSentinelOneAgent.agent_id AS CHAR) as AgentId'),
            'it.AssetId as AssetId',
        ];
    }

    public static function getSentinelOneAssetListingSortColumns(): array
    {
        return [
            'ComputerName',
            'ExternalIP',
            'OSName',
            'OSType',
            'SerialNumber',
            'UUID',
            'LastSuccessfulScanDate',
            'Physical',
            'AgentId',
            'ItemTechId',
            'AgentId',
            'AssetId',
        ];
    }

    /**
     * Get the list of columns used in Smart Asset search feature.
     *
     * This includes common asset identification fields.
     *
     * @return array<string> List of searchable asset column names.
     */
    public static function getSmartAssetSearchColumns(): array
    {
        return [
            'ItemTechId',
            'ClientId',
            'Brand',
            'AssetId',
            'ProductId',
            'Tag',
            'HostName',
            'SerialNumber',
            'MacAddress',
            'ProductVersion',
        ];
    }

    /**
     * Get the selected columns for displaying Smart Asset data.
     *
     * Includes standard fields and conditional fields using CASE statements to transform attribute data.
     *
     * @return array<string|\Illuminate\Database\Query\Expression> List of columns and expressions.
     */
    public static function getSmartAssetSelectedColumns(): array
    {
        return [
            'ma.ItemTechId',
            'it.ClientId',
            'b.BrandName as Brand',
            'it.AssetId',
            'bpm.ProductId',
            'sscc.assetTag AS Tag',
            DB::raw("MAX(CASE WHEN tc.AttributeName = 'Computer/Host Name' THEN ita.TechAttributeValue END) AS HostName"),
            DB::raw("MAX(CASE WHEN tc.AttributeName = 'Serial Number' THEN ita.TechAttributeValue END) AS SerialNumber"),
            DB::raw("MAX(CASE WHEN tc.AttributeName = 'Mac Address' THEN ita.TechAttributeValue END) AS MacAddress"),
            DB::raw("MAX(CASE WHEN tc.AttributeName = 'Product Version' THEN ita.TechAttributeValue END) AS ProductVersion"),
        ];
    }

    /**
     * Get the selected columns for software information queries.
     *
     * Used for fetching installed software details per asset.
     *
     * @return array<string> List of software-related column names.
     */
    public static function getSelectedSoftwareColumns(): array
    {
        return [
            'SipSentinelOneAgentApplication.agent_application_name as AgentApplicationName',
            'SipSentinelOneAgentApplication.publisher as Publisher',
            'SipSentinelOneAgentApplication.version as Version',
            'it.AssetId as AssetId'
        ];
    }

    public static function getSelectedHardwareColumns(): array
    {
        return [
            'SipSentinelOneAgent.computer_name as ComputerName',
            'SipSentinelOneAgent.external_ip as ExternalIP',
            'SipSentinelOneAgent.os_name as OSName',
            'SipSentinelOneAgent.os_type as OSType',
            'SipSentinelOneAgent.serial_number as SerialNumber',
            'SipSentinelOneAgent.uuid as UUID',
            'SipSentinelOneAgent.last_successful_scan_date as LastSuccessfulScanDate',
            'SipSentinelNetworkInterface.physical as MacAddress',
            'SipSentinelNetworkInterface.gateway_mac_address as GatewayMacAddress',
            'SipSentinelOneAgent.core_count as CoreCount',
            'SipSentinelOneAgent.cpu_count as CpuCount',
            'SipSentinelOneAgent.cpu_id as CpuId',
            'SipSentinelOneAgent.model_name as ModelName',

        ];
    }

    public static function getSelectedHardwareGroupedColumns(): array
    {
        return [
            'SipSnowCmdbModel.name',
            'SipSnowCmdbCi.serialNumber',
            'SipSnowCoreCompany.name',
            'SipSnowCmdbComputer.cpuManufacturer',
            'SipSnowCmdbComputer.cpuType',
            'SipSnowCmdbComputer.cpuSpeed',
            'SipSnowCmdbComputer.cpuCoreCount',
            'SipSnowCmdbComputer.diskSpace',
            'SipSnowCmdbComputer.sysId'
        ];
    }

    public static function getSelectedNetworkColumns(): array
    {
        return [
            'SipSentinelNetworkInterface.interface_name as InterfaceName',
            'SipSentinelNetworkInterface.gateway_ip as Gateway',
            'SipSentinelNetworkInterface.inet as Ipv4',
            'SipSentinelNetworkInterface.physical as MacAddress',
        ];
    }

    public static function getUnmatchableAssetColumns(): array
    {
        return [
            "Brand",
            "ProductDescription",
            "MacAddress",
            "IPAddress",
        ];
    }
}
