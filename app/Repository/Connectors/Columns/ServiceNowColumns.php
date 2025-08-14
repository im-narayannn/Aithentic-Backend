<?php

namespace App\Repository\Connectors\Columns;

use Illuminate\Support\Facades\DB;

/**
 * Class ServiceNowColumns
 *
 * Provides centralized definitions for column selections used in ServiceNow-related database queries.
 */
final class ServiceNowColumns
{
    /**
     * Get the columns selected for the ServiceNow Asset Listing query.
     *
     * @return array<string> List of selected column names with aliases.
     */
    public static function getServiceNowAssetListingSelectedColumns(): array
    {
        return [
            'SipSnowCmdbComputer.assetTag as Tag',
            'SipSnowCmdbCi.name as HostName',
            'SipSnowCmdbComputer.ipAddress as IPAddress',
            'SipSnowCmdbComputer.serialNumber as SerialNumber',
            'SipSnowCmdbComputer.macAddress as MacAddress',
            'SipSnowCoreCompany.name as Brand',
            'SipSnowCmdbComputer.lastDiscovered as LastRun',
            'SipSnowCmdbComputer.sysId as SysId',
            'it.AssetId',
            'SipSnowCmdbModel.name as Model',
            'SipSnowCmdbComputer.os as OsName',
            'SipSnowCmdbComputer.businessUnit',
            'SipSnowAlmAsset.purchaseDate as AssetPurchaseDate',
            'SipSnowAlmAsset.poNumber as PoNumber',
            'SipSnowCmdbSoftwareInstance.itemTechId as item_tech_id'
        ];
    }

    /**
     * Get the columns used for GROUP BY clause in the ServiceNow Asset Listing query.
     *
     * These should match the non-aggregated fields from the selected columns.
     *
     * @return array<string> List of group by column names.
     */
    public static function getServiceNowAssetListGroupByColumns(): array
    {
        return [
            'SipSnowCmdbComputer.assetTag',
            'SipSnowCmdbCi.name',
            'SipSnowCmdbComputer.ipAddress',
            'SipSnowCmdbComputer.serialNumber',
            'SipSnowCmdbComputer.macAddress',
            'SipSnowCoreCompany.name',
            'SipSnowCmdbComputer.lastDiscovered',
            'SipSnowCmdbComputer.sysId',
            'it.AssetId',
            'SipSnowCmdbModel.name',
            'SipSnowCmdbComputer.os',
            'SipSnowCmdbComputer.businessUnit',
            'SipSnowAlmAsset.purchaseDate',
            'SipSnowAlmAsset.poNumber',
            'SipSnowCmdbSoftwareInstance.itemTechId'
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
            'SipSnowCmdbSoftware.SoftwareVersion',
            'SipSnowCmdbSoftware.SoftwareName',
            'SipSnowCoreCompany.name AS Publisher',
            'it.AssetId',
        ];
    }

    public static function getSelectedHardwareColumns(): array
    {
        return [
            //Bios Coulmns
            'SipSnowCmdbModel.name as SMODEL',
            'SipSnowCmdbCi.serialNumber as SSN',
            'SipSnowCoreCompany.name as BMANUFACTURER',
            // Processor columns
            'SipSnowCmdbComputer.cpuManufacturer as cpu-manufacturer',
            'SipSnowCmdbComputer.cpuType as type',
            'SipSnowCmdbComputer.cpuSpeed as cpu-speed',
            'SipSnowCmdbComputer.cpuCoreCount as cpu-cores',
            // Storage columns
            'SipSnowCmdbComputer.diskSpace as storage-size_gb'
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
}
