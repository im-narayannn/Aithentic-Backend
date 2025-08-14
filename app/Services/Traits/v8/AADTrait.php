<?php

namespace App\Services\Traits\v8;

use App\Models\SuggestedMatchesData;
use App\Models\SuggestedMatchesMetaData;
use App\Models\Technology\ItemTech;
use App\Models\Technology\TechAttributes;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

trait AADTrait {

    /**
     * This function fetches OCS assets from the OCS database and returns them in a grouped format.
     */
    public function getAADAssetsGrouped($clientId, $perPage, $offset, $req) {
        try {
            $search = $req->OCSSearchInput ?? '';

            /**
             * Query to fetch the agent installed assets from OCS
             */
            $innerOCSQuery = $this->getOCSAgentQuery($req, $clientId, '4');
            $innerOCSQuery->select(
                MACADDRESS_COLUMN_ALIAS,
                DB::raw('NULL as ProductDescription'),
                MANUFACTURER_COLUMN_ALIAS,
                'n.IPADDRESS AS IPAddress',
                'ai.HARDWARE_ID as EntityId',
                DB::raw('1 as DataSourceId')
            );

            /**
             *  Query to fetch the discovered assets(IP & SNMP) from OCS
             */
            $innerIPQuery = $this->getOCSDiscoveredAgentQuery($req, $clientId);
            $innerIPQuery->select(
                'ip.MAC as MacAddress',
                DB::raw(
                    "CASE
                        WHEN snmp.DefaultDescription = ''
                        THEN NULL
                        ELSE snmp.DefaultDescription
                    END as ProductDescription"
                ),
                DB::raw('NULL as Manufacturer'),
                'ip.IP as IPAddress',
                'ip.ID as EntityId',
                DB::raw('CASE
                WHEN snmp.ID IS NOT NULL THEN 3
                WHEN ip.ID IS NOT NULL THEN 2
                ELSE null
            END AS DataSourceId')
            );

            $innerOCSQuery->unionAll($innerIPQuery);

            $secondLevelQuery = DB::connection()->query()->fromSub($innerOCSQuery, 'q')
                ->leftJoin(
                    "{$this->ocsDbName}MacAddresses as mac",
                    DB::raw('CONCAT(SUBSTR(q.MacAddress, 1, 8))'),
                    '=',
                    'mac.MacAddress'
                )
                ->leftJoin(
                    "{$this->ocsDbName}MacAddresses as mac1",
                    DB::raw('CONCAT(SUBSTR(q.MacAddress, 1, 13))'),
                    '=',
                    'mac1.MacAddress'
                )
                ->leftJoin(
                    "{$this->ocsDbName}MacAddresses as mac2",
                    DB::raw('CONCAT(SUBSTR(q.MacAddress, 1, 11))'),
                    '=',
                    'mac2.MacAddress'
                )
                ->selectRaw("
                    MAX(q.MacAddress) AS MacAddress,
                    MAX(q.IPAddress) AS IPAddress,
                    MAX(q.ProductDescription) AS ProductDescription,
                    COALESCE(
                        NULLIF(
                            MAX(q.Manufacturer),
                            ''
                        ),
                        MAX(mac.CompanyName),
                        MAX(mac1.CompanyName),
                        MAX(mac2.CompanyName),
                        'Private'
                    ) AS Brand,
                    q.EntityId,
                    q.DataSourceId
                ")
                ->groupBy("q.EntityId", 'q.DataSourceId');

            $finalQuery = DB::connection()->query()->fromSub($secondLevelQuery, 'q1')
                ->select(
                    'q1.ProductDescription',
                    'q1.Brand',
                    DB::raw('COUNT(q1.Brand) as count')
                )
                ->when($search, function ($query) use ($search) {
                    return $query->where(function ($query) use ($search) {
                        $query->where('q1.Brand', 'LIKE', "%{$search}%")
                            ->orWhere('q1.ProductDescription', 'LIKE', "%{$search}%")
                            ->orWhere('q1.IPAddress', 'LIKE', "%{$search}%")
                            ->orWhere('q1.MacAddress', 'LIKE', "%{$search}%");
                    });
                })
                ->when($req->OCSBrand, fn($q) => $q->whereIn('Brand', $req->OCSBrand))
                ->groupBy('q1.ProductDescription', 'q1.Brand')
                ->orderBy('Brand', 'ASC')
                ->limit($perPage + 1)  // Fetch one more than perPage to check if there's more data
                ->offset($offset)->get();

            $response = [];
            $response['data'] = $finalQuery->slice(0, $perPage);
            $response['hasMore'] = $finalQuery->count() > $perPage;
            return $response;
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Get the list of tables to join and their respective columns for the left joins.
     */
    public function getLeftJoinsTable($tagColumn, $entityIdColumn, $dataSourceId = null) {
        return [
            [
                'table' => "{$this->ocsDbName}bios as b",
                'col1' => 'b.HARDWARE_ID',
                'col2' => 'ai.HARDWARE_ID'
            ],
            [
                'table' => DB::raw("({$this->getOCSNetworkQuery()}) as n"),
                'col1' => 'n.HARDWARE_ID',
                'col2' => 'ai.HARDWARE_ID',
                'additional' => function ($join) {
                    $join->where('n.rn', '=', 1);
                }
            ],
            [
                'table' => "{$this->ocsDbName}tag_client_link as tcl",
                'col1' => 'tcl.TAG',
                'col2' => "{$tagColumn}.TAG",
            ],
            [
                'table' => "{$this->apiDbName}.MatchedAssets as ma",
                'col1' => 'ma.EntityId',
                'col2' => "{$entityIdColumn}",
                'additional' => function ($join) use ($dataSourceId) {
                    $join->where("ma.MatchedAssetsStatus", '=', "Active")
                        ->where("ma.DataSourceId", "=", $dataSourceId);
                }
            ],
            [
                'table' => "{$this->ocsDbName}hardware as h",
                'col1' => 'h.ID',
                'col2' => 'ai.HARDWARE_ID'
            ],
            [
                'table' => "{$this->ocsDbName}cpus as cpus",
                'col1' => 'cpus.HARDWARE_ID',
                'col2' => 'ai.HARDWARE_ID'
            ]
        ];
    }

    /**
     * Define and return the SQL sub query for the 'networks' table.
     */
    private function getOCSNetworkQuery(): string {
        $macColumn = "MACADDR";
        return "
            SELECT
                HARDWARE_ID AS HARDWARE_ID,
                $macColumn AS MACADDR,
                IPADDRESS AS IPADDRESS,
                IPMASK AS IPMASK,
                ROW_NUMBER() OVER (
                    PARTITION BY HARDWARE_ID
                    ORDER BY STATUS DESC, ID ASC
                ) AS rn
            FROM
                {$this->ocsDbName}networks
            WHERE
                IPMASK <> '" . config('app.invalid_ip_mask') . "'
                AND $macColumn REGEXP '" . MAC_ADDRESS_REGEX . "'
                AND NOT $macColumn REGEXP '" . MAC_ADDRESS_SAME_OCTETS_REGEX . "'
        ";
    }


    /**
     * Apply common filters to a query based on request parameters.
     */
    public function applyCommonFilters($query, $clientId, $req, $macColumn, $tagColumn, $subNetColumn, $isDetailedOCSData = false) {
        return $query->where('tcl.CLIENTID', $clientId)
            ->when(
                !$isDetailedOCSData,
                fn($q) => $q->whereNull('ma.MatchedAssetsId')
            )
            ->when(
                $isDetailedOCSData,
                fn($q) => $q->where("ai.HARDWARE_ID", $req->EntityId)
            )
            ->when(
                isset($req->OCSMacAddress) && count($req->OCSMacAddress),
                fn($q) => $q->whereIn("{$macColumn}", $req->OCSMacAddress)
            )
            ->when(
                isset($req->OCSTags) && count($req->OCSTags),
                fn($q) => $q->whereIn("{$tagColumn}", $req->OCSTags)
            )
            ->when(
                isset($req->OCSSubnet) && count($req->OCSSubnet),
                fn($q) => $q->whereIn("{$subNetColumn}", $req->OCSSubnet)
            );
    }

    /**
     * This function fetches system assets and returns them in a grouped format.
     */
    public function getSystemAssetsGrouped($clientId, $pageType, $perPage, $req) {
        try {
            $search = $req->SystemSearchInput;
            return DB::table(DB::raw("
                (SELECT
                    b.BrandName AS Brand,
                    b.BrandId,
                    bpm.ProductDescription,
                    bpm.ProductId as Product,
                    it.ItemTechStatus,
                    it.LifeCycleStatusId,
                    it.ItemTechId,
                    it.DepartmentId AS DepartmentId,
                    d.DepartmentName AS DepartmentName,
                    lt.LocationTypeName as LocationName,
                    it.AssetId AS AssetId
                FROM
                    ItemTech AS it
                INNER JOIN Brand AS b ON b.BrandId = it.BrandId
                INNER JOIN BrandProductMaster AS bpm ON bpm.BrandProductId = it.BrandProductId
                INNER JOIN Department AS d ON d.DepartmentId = it.DepartmentId
                LEFT JOIN AddressBook AS ab ON ab.AddressBookId = it.AddressBookId
                LEFT JOIN LocationType as lt ON lt.LocationTypeId = ab.LocationTypeId
                WHERE
                    it.ClientId = ?
                    AND it.TechTypesId = 1
                    AND it.LifeCycleStatusId NOT IN (5, 10)
                    AND it.ItemTechId NOT IN (
                        SELECT ItemTechId FROM MatchedAssets AS ma where ma.MatchedAssetsStatus = 'Active'
                    )
                    AND it.ItemTechStatus = 'Active'
                ) AS q"))
                ->setBindings([$clientId])
                ->select(DB::raw('Brand, ProductDescription, BrandId, COUNT(Brand) AS count'))
                ->when($pageType == "next", fn($q) => $q->where('BrandId', '>', $req->BrandId ?? ''))
                ->when($pageType == "prev", fn($q) => $q->where('BrandId', '>=', $req->BrandId ?? ''))
                ->when(
                    $search,
                    fn($q) => $q->where(fn($q) =>
                    $q->where("Brand", "like", "%{$search}%")
                        ->orWhere("ProductDescription", "like", "%{$search}%")
                        ->orWhere("AssetId", "like", "%{$search}%"))
                )
                ->when($req->SystemBrand, fn($q) => $q->whereIn('Brand', $req->SystemBrand))
                ->when($req->SystemProduct, fn($q) => $q->whereIn('Product', $req->SystemProduct))
                ->when($req->SystemDepartment, fn($q) => $q->whereIn('DepartmentName', $req->SystemDepartment))
                ->when($req->SystemLocation, fn($q) => $q->whereIn('LocationName', $req->SystemLocation))
                ->groupBy('Brand', 'ProductDescription', 'BrandId')
                ->orderBy('BrandId', 'ASC')
                ->limit($perPage + 1)
                ->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function is used to fetch system assets based on the brand name and product description.
     */
    public function getSystemAssetsWithBrand($req, $clientId, $itemTechId) {
        try {
            return DB::connection()->query()->fromSub(function ($query) use ($clientId) {
                $query->from('ItemTech')->join('Brand as b', 'b.BrandId', 'ItemTech.BrandId')
                    ->join('BrandProductMaster as bpm', 'bpm.BrandProductId', 'ItemTech.BrandProductId')
                    ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'ItemTech.AddressBookId')
                    ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                    ->join('Department as d', 'd.DepartmentId', '=', 'ItemTech.DepartmentId')
                    ->join('TechGroup as tg', 'tg.TechGroupId', '=', 'ItemTech.TechGroupId') // to be removed
                    ->where('ItemTech.ClientId', $clientId)
                    ->where('ItemTech.TechTypesId', ItemTech::HARDWARE)
                    ->join('v_ItemAssigned as assign', 'assign.ItemAssignedId', '=', 'ItemTech.ItemAssignedId')
                    ->where('tg.TechGroupStatus', '<>', ItemTech::DELETED) // to be removed
                    ->selectRaw('
                        b.BrandId,
                        ItemTech.ItemTechId,
                        b.BrandName as Brand,
                        bpm.ProductId,
                        bpm.ProductDescription,
                        ItemTech.AssetId,
                        ItemTech.DepartmentId,
                        ItemTech.AddressBookId,
                        lt.LocationTypeName as LocationName,
                        d.DepartmentName,
                        assign.AssignedName,
                        ItemTech.ItemTechStatus,
                        ItemTech.LifeCycleStatusId,
                        (select itr.TechAttributeValue from ItemTechAttributes as itr
                            join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                            where AttributeName = ? and ItemTechId = ItemTech.ItemTechId) as HostName,
                        (select itr.TechAttributeValue from ItemTechAttributes as itr
                            join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                            where AttributeName = ? and ItemTechId = ItemTech.ItemTechId) as MacAddress,
                        (select itr.TechAttributeValue from ItemTechAttributes as itr
                            join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                            where AttributeName = ? and ItemTechId = ItemTech.ItemTechId) as SerialNumber
                ', ['Computer/Host Name', 'Mac Address', 'Serial Number']
                );
            }, 'b')
                ->when(count($req->SystemBrand), fn($q) => $q->whereIn('Brand', $req->SystemBrand))
                ->when(count($req->SystemProduct), fn($q) => $q->whereIn('ProductId', $req->SystemProduct))
                ->when(count($req->SystemDepartment), fn($q) => $q->whereIn('DepartmentName', $req->SystemDepartment))
                ->when(count($req->SystemLocation), fn($q) => $q->whereIn('LocationName', $req->SystemLocation))
                ->when($itemTechId, fn($q) => $q->where('ItemTechId', '>', $itemTechId))
                ->when(
                    $req->SystemSearchInput,
                    fn($q) => $q->where(fn($q) =>
                    $q->where("ProductId", "like", "%{$req->SystemSearchInput}%")
                        ->orWhere("AssetId", "like", "%{$req->SystemSearchInput}%")
                        ->orWhere("MacAddress", "like", "%{$req->SystemSearchInput}%")
                        ->orWhere("ProductDescription", "like", "%{$req->SystemSearchInput}%")
                        ->orWhere("Brand", "like", "%{$req->SystemSearchInput}%"))
                )
                ->where('ItemTechStatus', ACTIVE)
                ->when($req->Brand, fn($q) => $q->where('Brand', $req->Brand))
                ->when($req->ProductDescription, function ($query) use ($req) {
                    $query->where('ProductDescription', $req->ProductDescription);
                }, function ($query) {
                    $query->whereNull('ProductDescription');
                })
                ->whereNotIn('LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED])
                ->whereNotIn('ItemTechId', function ($q) use($clientId) {
                    $q->select('ItemTechId')
                        ->from(MATCHED_ASSETS)
                        ->where(MA_STATUS, ACTIVE)
                        ->where('ClientId', $clientId);
                })->limit($this->perPage)->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function is used to fetch OCS assets based on the brand name and product description.
     */
    public function getAADAssetsWithBrand($clientId, $req) {
        try {
            $search = $req->OCSSearchInput ?? '';
            $currentPage = 1;
            if (isset($req->id)) {
                $currentPage = $req->id;
            }
            $perPage   = $req->PerPage ?? 100;
            $nextPage = $currentPage + 1;
            $offset = (($currentPage) - 1) * $perPage;

            /**
             * Query to fetch the agent installed assets from OCS.
             */
            $innerOCSQuery = $this->getOCSAgentQuery($req, $clientId, 6);
            $innerOCSQuery->select(
                'ai.HARDWARE_ID as HardwareId',
                'ai.TAG as Tag',
                'h.USERID as ConnectedUser',
                'h.NAME as HostName',
                'h.UUID as UUID',
                'h.WORKGROUP as WorkGroup',
                'h.IPADDR as IPAddress',
                MACADDRESS_COLUMN_ALIAS,
                'n.IPMASK as Subnet',
                'n.MACADDR as Id',
                'b.SMODEL as Model',
                DB::raw('true as AgentInstalled'),
                'cpus.TYPE as Processor',
                DB::raw('NULL as ipId'),
                DB::raw('NULL as snmpId'),
                DB::raw('NULL as ProductDescription'),
                DB::raw('NULL as DefaultName'),
                'b.SSN as SerialNumber',
                DB::raw("(
                    SELECT SUM(storages.DISKSIZE)
                    FROM {$this->ocsDbName}storages
                    WHERE storages.HARDWARE_ID = ai.HARDWARE_ID
                ) as Capacity"),
                'b.SMANUFACTURER as Manufacturer',
                'ai.HARDWARE_ID as EntityId',
                DB::raw('1 as DataSourceId')
            );

            /**
             * Query to fetch the discovered assets(IP & SNMP) from OCS.
             */
            $innerIPQuery = $this->getOCSDiscoveredAgentQuery($req, $clientId);
            $innerIPQuery->select(
                'ip.HARDWARE_ID as HardwareId',
                'ip.TAG as Tag',
                DB::raw('NULL as ConnectedUser'),
                DB::raw('NULL as HostName'),
                DB::raw('NULL as UUID'),
                DB::raw('NULL as WorkGroup'),
                'ip.IP as IPAddress',
                'ip.MAC as MacAddress',
                DB::raw('INET_NTOA((INET_ATON(ip.IP) & INET_ATON(ip.MASK))) as Subnet'),
                'ip.MAC as Id',
                DB::raw('NULL as Model'),
                DB::raw('FALSE as AgentInstalled'),
                DB::raw('NULL as Processor'),
                'ip.ID as ipId',
                'snmp.ID as snmpId',
                DB::raw('(CASE WHEN snmp.DefaultDescription = "" THEN NULL
                ELSE snmp.DefaultDescription END) as ProductDescription'),
                'snmp.DefaultName as DefaultName',
                DB::raw('NULL as SerialNumber'),
                DB::raw('NULL as Capacity'),
                DB::raw('NULL as Manufacturer'),
                DB::raw('CASE
                    WHEN snmp.ID IS NOT NULL THEN snmp.ID
                    ELSE ip.ID
                END AS EntityId'),
                DB::raw('CASE
                    WHEN snmp.ID IS NOT NULL THEN 3
                    WHEN ip.ID IS NOT NULL THEN 2
                    ELSE null
                END AS DataSourceId')
            );

            $innerOCSQuery->unionAll($innerIPQuery);

            $secondLevelQuery = DB::connection()->query()->fromSub($innerOCSQuery, 'q')
                ->leftJoin(
                    "{$this->ocsDbName}MacAddresses as mac",
                    DB::raw('CONCAT(SUBSTR(q.MacAddress, 1, 8))'),
                    '=',
                    'mac.MacAddress'
                )
                ->leftJoin(
                    "{$this->ocsDbName}MacAddresses as mac1",
                    DB::raw('CONCAT(SUBSTR(q.MacAddress, 1, 13))'),
                    '=',
                    'mac1.MacAddress'
                )
                ->leftJoin(
                    "{$this->ocsDbName}MacAddresses as mac2",
                    DB::raw('CONCAT(SUBSTR(q.MacAddress, 1, 11))'),
                    '=',
                    'mac2.MacAddress'
                )
                ->selectRaw("
                    MAX(`HardwareId`) AS `HardwareId`,
                    MAX(`Tag`) AS `Tag`,
                    MAX(`ConnectedUser`) AS `ConnectedUser`,
                    MAX(`HostName`) AS `HostName`,
                    MAX(`UUID`) AS `UUID`,
                    MAX(`WorkGroup`) AS `WorkGroup`,
                    MAX(`IPAddress`) AS `IPAddress`,
                    MAX(`q`.`MacAddress`) AS `MacAddress`,
                    MAX(`Subnet`) AS `Subnet`,
                    MAX(`q`.`Id`) AS `Id`,
                    MAX(`Model`) AS `Model`,
                    MAX(`AgentInstalled`) AS `AgentInstalled`,
                    MAX(`Processor`) AS `Processor`,
                    MAX(`ipId`) AS `ipId`,
                    MAX(`snmpId`) AS `snmpId`,
                    MAX(`SerialNumber`) AS `SerialNumber`,
                    MAX(`ProductDescription`) AS `ProductDescription`,
                    MAX(`DefaultName`) AS `DefaultName`,
                    MAX(`Capacity`) AS `Capacity`,
                    EntityId,
                    DataSourceId,
                    {$nextPage} AS GroupCombinationId,
                    COALESCE(
                        NULLIF(
                            MAX(q.Manufacturer),
                            ''
                        ),
                        MAX(mac.CompanyName),
                        MAX(mac1.CompanyName),
                        MAX(mac2.CompanyName),
                        'Private'
                    ) AS Brand
                ")
                ->groupBy("q.EntityId", 'q.DataSourceId');

            return DB::connection()->query()->fromSub($secondLevelQuery, 'q1')
                ->select('*')
                ->when($search, function ($query) use ($search) {
                    return $query->where(function ($query) use ($search) {
                        $query->where('Brand', 'LIKE', "%{$search}%")
                            ->orWhere('ProductDescription', 'LIKE', "%{$search}%")
                            ->orWhere('IPAddress', 'LIKE', "%{$search}%")
                            ->orWhere('MacAddress', 'LIKE', "%{$search}%");
                    });
                })
                ->when(
                    $req->Brand,
                    fn($q) => $q->where(DB::raw('TRIM(Brand)'), trim($req->Brand))
                )
                ->when($req->ProductDescription, function ($query) use ($req) {
                    $query->where('ProductDescription', $req->ProductDescription);
                }, function ($query) {
                    $query->whereNull('ProductDescription');
                })
                ->limit($perPage)->offset($offset)->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Returns a query for fetching only OCS assets with the agent installed.
     */
    public function getOCSAgentQuery($req, $clientId, $arrayOffSet, $isDetailedOCSData = false) {
        try {
            $tableJoins = array_slice($this->getLeftJoinsTable('ai', 'ai.HARDWARE_ID', OCS_AGENT_SOURCE_ID), 0, $arrayOffSet);
            $innerOCSQuery = DB::table("{$this->ocsDbName}accountinfo as ai");
            foreach ($tableJoins as $join) {
                $innerOCSQuery->leftJoin($join['table'], function ($q) use ($join) {
                    $q->on($join['col1'], "=", $join['col2']);
                    if (isset($join['additional'])) {
                        $join['additional']($q);
                    }
                });
            }
            return $this->applyCommonFilters(
                $innerOCSQuery,
                $clientId,
                $req,
                'n.MACADDR',
                'ai.TAG',
                'n.IPMASK',
                $isDetailedOCSData
            );
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Returns a query for fetching only OCS discovered assets without the agent installed.
     */
    public function getOCSDiscoveredAgentQuery($req, $clientId) {
        try {
            $tableJoins = array_slice($this->getLeftJoinsTable('ip', 'ip.ID'), 2, 2);
            $innerIPQuery = DB::table("{$this->ocsInternalDbName}.ip_discovery as ip")
                ->leftJoin("{$this->ocsInternalDbName}.snmp_data as snmp", 'snmp.DefaultMac', '=', 'ip.MAC')
                ->where(macAddressFilter('ip.MAC'));
            foreach ($tableJoins as $join) {
                $innerIPQuery->leftJoin($join['table'], function ($q) use ($join) {
                    $q->on($join['col1'], "=", $join['col2']);
                    if (isset($join['additional'])) {
                        $join['additional']($q);
                    }
                });
            }
            $innerIPQuery->when(isset($req->AgentInstalled), fn($q) => $q->where('ip.TAG', '0'));
            return $this->applyCommonFilters(
                $innerIPQuery,
                $clientId,
                $req,
                'ip.MAC',
                'ip.TAG',
                'ip.MASK'
            );
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Get the ranked CVE data with row numbers.
     *
     * This function constructs a subquery that selects CVE information along
     * with a calculated row number (rn) for each unique combination of
     * HARDWARE_ID, SOFTWARE_NAME, and VERSION. The row number is used to
     * identify the highest CVSS score within those groups.
     *
     * @return \Illuminate\Support\Collection
     */
    public function getRankedCveData() {
        $clientId = auth('api')->user()->userClientLink->ClientId;
        return "
            SELECT
                tcl.CLIENTID,
                cve.ID,
                cve.HARDWARE_ID,
                cve.SOFTWARE_NAME,
                cve.VERSION,
                cve.CVSS,
                ROW_NUMBER() OVER (
                    PARTITION BY cve.HARDWARE_ID, cve.SOFTWARE_NAME, cve.VERSION
                    ORDER BY CAST(cve.CVSS AS DECIMAL(10, 2)) DESC
                ) AS rn
            FROM {$this->ocsInternalDbName}.cve_search_computer AS cve
            INNER JOIN {$this->ocsDbName}accountinfo AS ai
                ON cve.HARDWARE_ID = ai.HARDWARE_ID
            INNER JOIN {$this->ocsDbName}tag_client_link AS tcl
                ON tcl.TAG = ai.TAG
            WHERE tcl.CLIENTID = {$clientId}
        ";
    }

    /**
     * This function is used to fetch the detail of particular ocs asset
     */
    public function getParticularOCSAssetDetails($req, $clientId) {
        try {
            $data = $this->getOCSAgentQuery($req, $clientId, 6, true);
            return $data->selectRaw(
                "ai.HARDWARE_ID as HardwareId,
                ai.TAG as Tag,
                n.MACADDR as `$this->macAddress`,
                h.IPADDR as IPAddress,
                ai.HARDWARE_ID as EntityId,
                'AgentInstalled' as EType,
                h.NAME as `$this->hostName`,
                b.SSN as `$this->serialNumber`,
                h.UUID as UUID",
            )->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function is used to fetch the detail of system asset
     */
    public function getParticularSystemAssetDetails($itemTechIds) {
        try {
            return DB::table('ItemTech')->whereIn("ItemTechId", $itemTechIds)
                ->selectRaw(
                    "ItemTech.ItemTechId,
                    ItemTech.AssetId,
                    ItemTech.BrandProductId,
                    ItemTech.LifeCycleStatusId,
                    ItemTech.UpdatedBy,
                    ItemTech.Comment,
                    ItemTech.UpdatedBy,
                    ItemTech.UpdatedAt,
                    ItemTech.CreatedBy,
                    (
                        select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = ItemTech.ItemTechId
                    ) as '{$this->hostName}',
                    (
                        select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = ItemTech.ItemTechId
                    ) as '{$this->macAddress}',
                    (
                        select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = ItemTech.ItemTechId
                    ) as '{$this->serialNumber}'",
                    [
                        $this->hostName,
                        $this->macAddress,
                        $this->serialNumber
                    ]
                )->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function is used to fetch the detail of system asset
     */
    public function getParticularIPAssetDetails($req) {
        try {
            if ($req->EType == "IP") {
                $data = DB::table("{$this->ocsInternalDbName}.ip_discovery")
                    ->where('ID', $req->EntityId)
                    ->selectRaw(
                        "HARDWARE_ID as HardwareId,
                        TAG as Tag,
                        MAC as `$this->macAddress`,
                        IP as IPAddress,
                        ID as EntityId,
                        'IP' as EType,
                        NULL as `$this->hostName`,
                        NULL as `$this->serialNumber`,
                        NULL as UUID"
                    );
            } else {
                $data = DB::table("{$this->ocsInternalDbName}.snmp_data")
                    ->join(
                        "{$this->ocsDbName}accountinfo as ai",
                        "ai.TAG",
                        "snmp_data.TAG"
                    )
                    ->where('ID', $req->EntityId)
                    ->selectRaw(
                        "ai.HARDWARE_ID as HardwareId,
                        ai.TAG as Tag,
                        DefaultMac as `$this->macAddress`,
                        DefaultAddressIP as IPAddress,
                        snmp_data.ID AS EntityId,
                        'SNMP' as EType,
                        NULL as `$this->hostName`,
                        NULL as `$this->serialNumber`,
                        NULL as UUID"
                    );
            }
            return $data->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public function ocsAgentQuery($perPage, $offset, $lastRun = null, $isDelta = null) {
        $query = DB::table($this->ocsDbName.ACCOUNT_INFO_AS_AI)
            ->selectRaw("
                ai.HARDWARE_ID as HardwareId,
                n.MACADDR as MacAddress,
                h.IPADDR as IPAddress,
                ai.TAG as Tag,
                h.USERID as ConnectedUser,
                h.NAME as HostName,
                n.IPMASK as Subnet,
                true as AgentInstalled,
                NULL as ipId,
                NULL as snmpId,
                NULL as ProductDescription,
                NULL as DefaultName,
                b.SSN as SerialNumber,
                b.SMANUFACTURER as OCS_Manufacturer1,
                tcl.CLIENTID as ClientId,
                ai.HARDWARE_ID as EntityId,
                1 AS DataSourceId
            ")
            ->leftJoin($this->ocsDbName. BIOS_AS_B, "b.HARDWARE_ID", "=", "ai.HARDWARE_ID")
            ->leftJoin($this->ocsDbName. HARDWARE_AS_H, "h.ID", "=", "ai.HARDWARE_ID")
            ->leftJoin($this->ocsDbName. NETWORKS_AS_N, "n.HARDWARE_ID", "=", "ai.HARDWARE_ID")
            ->when(hasValue($isDelta), fn($q) => $q->where('h.LASTCOME', '>=', $lastRun))
            ->where(macAddressFilter('n.MACADDR'))
            ->limit($perPage)->offset($offset);
        $query = $this->tagClientLinkJoin($query, 'ai.TAG');
        $query = $this->filterByClientId($query, 'tcl.CLIENTID');
        return $query;
    }

    public function ipDiscoveryQuery($perPage, $offset, $lastRun = null, $isDelta = null) {
        $query = DB::table("{$this->ocsInternalDbName}.ip_discovery as ip")
            ->where(macAddressFilter('ip.MAC'))
            ->selectRaw("
                    ip.HARDWARE_ID as HardwareId,
                    ip.MAC as MacAddress,
                    ip.IP as IPAddress,
                    ip.TAG as Tag,
                    NULL as ConnectedUser,
                    NULL as HostName,
                    NULL as Subnet,
                    NULL as AgentInstalled,
                    ip.ID as ipId,
                    NULL as snmpId,
                    NULL as ProductDescription,
                    ip.NAME as DefaultName,
                    NULL as SerialNumber,
                    NULL as OCS_Manufacturer1,
                    tcl.CLIENTID as ClientId,
                    ip.ID as EntityId,
                    2 AS DataSourceId
                ")
            ->when(hasValue($isDelta), fn($q) => $q->where('ip.UPDATED_AT', '>=', $lastRun))
            ->limit($perPage)->offset($offset);
        $query = $this->tagClientLinkJoin($query, 'ip.TAG');
        $query = $this->filterByClientId($query, 'tcl.CLIENTID');
        return $query;
    }

    public function snmpDiscoveryQuery($perPage, $offset, $lastRun = null, $isDelta = null) {
        $query = DB::table("{$this->ocsInternalDbName}.snmp_data as snmp")
            ->selectRaw("
                ai.HARDWARE_ID as HardwareId,
                snmp.DefaultMac as MacAddress,
                DefaultAddressIP as IPAddress,
                snmp.TAG as Tag,
                NULL as ConnectedUser,
                NULL as HostName,
                NULL as Subnet,
                NULL as AgentInstalled,
                NULL as ipId,
                snmp.ID as snmpId,
                snmp.DefaultDescription as ProductDescription,
                snmp.DefaultName,
                NULL as SerialNumber,
                NULL as OCS_Manufacturer1,
                snmp.ClientId as ClientId,
                snmp.ID as EntityId,
                3 AS DataSourceId
            ")
            ->leftJoin("{$this->ocsDbName}accountinfo as ai", "ai.TAG", "=", "snmp.TAG")
            ->where(macAddressFilter('snmp.DefaultMac'))
            ->when(hasValue($isDelta), fn($q) => $q->where('snmp.UPDATED_AT', '>=', $lastRun))
            ->limit($perPage)->offset($offset);
        $query = $this->filterByClientId($query, 'snmp.ClientId');
        return $query;
    }

    public function matchedAssetsJoin(Builder $query, string $entityColumn): Builder {
        return $query->leftJoin("{$this->apiDbName}.MatchedAssets as ma", function ($join) use ($entityColumn) {
            $join->on("ma.EntityId", "=", $entityColumn)
                ->where("ma.MatchedAssetsStatus", "Active");
        });
    }

    public function tagClientLinkJoin(Builder $query, string $tagColumn): Builder {
        return $query->leftJoin("{$this->ocsDbName}tag_client_link as tcl", "tcl.TAG", "=", $tagColumn);
    }

    public function filterByClientId(Builder $query, string $clientIdColumn): Builder {
        return $query->where($clientIdColumn, $this->clientId);
    }

    public function ocsFilterData($clientId) {
        try {
            $viewMergedOcsDataV1Union1Data = $this->getVMergedOcsDataV1Union1($clientId);
            $viewMergedOcsDataV1Union2Data = $this->getVMergedOcsDataV1Union2($clientId);
            $mergeDataQuery = $viewMergedOcsDataV1Union1Data->unionAll($viewMergedOcsDataV1Union2Data);
            $mergeDataQuery = DB::table(DB::raw("({$mergeDataQuery->toSql()}) as q"))
                ->mergeBindings($mergeDataQuery);
            return $mergeDataQuery
                ->leftJoin("{$this->ocsDbName}MacAddresses as mac", function ($join) {
                    $join->on(DB::raw('substr(mac.MacAddress, 1, 8)'), '=', DB::raw('substr(q.MacAddress, 1, 8)'));
                })
                ->leftJoin("{$this->ocsDbName}MacAddresses as mac1", function ($join) {
                    $join->on(DB::raw('substr(mac1.MacAddress, 1, 13)'), '=', DB::raw('substr(q.MacAddress, 1, 13)'));
                })
                ->leftJoin("{$this->ocsDbName}MacAddresses as mac2", function ($join) {
                    $join->on(DB::raw('substr(mac2.MacAddress, 1, 11)'), '=', DB::raw('substr(q.MacAddress, 1, 11)'));
                })
                ->select(
                    'q.Tag',
                    'q.IPAddress',
                    'q.MacAddress',
                    'q.Subnet',
                    DB::raw('COALESCE(q.Manufacturer, mac.CompanyName, mac1.CompanyName, mac2.CompanyName, "Private") AS Brand')
                )
                ->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
    public function getVMergedOcsDataV1Union2($clientId) {
        try {
            return DB::table("{$this->ocsInternalDbName}.ip_discovery as ip")
                ->leftJoin("{$this->ocsInternalDbName}.snmp_data as snmp", 'snmp.defaultmac', '=', 'ip.MAC')
                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", function ($join) {
                    $join->on('ma.EntityId', '=', 'ip.ID')
                        ->where(MA_STATUS, '=', ACTIVE)
                        ->where('ma.DataSourceId', '=', OCS_IP_SOURCE_ID);
                })
                ->leftJoin("{$this->ocsDbName}tag_client_link as tc", function ($join) {
                    $join->on('tc.TAG', '=', 'ip.TAG')
                        ->where('tc.STATUS', '=', 'Active');
                })
                ->where('tc.CLIENTID', '=', $clientId)
                ->whereNull('ma.MatchedAssetsId')
                ->where('ip.mac', 'REGEXP', MAC_ADDRESS_REGEX)
                ->where('ip.mac', 'NOT REGEXP', MAC_ADDRESS_SAME_OCTETS_REGEX)
                ->select(
                    'ip.tag AS Tag',
                    'ip.ip AS IPAddress',
                    'ip.mac AS MacAddress',
                    DB::raw('inet_ntoa(inet_aton(ip.ip) & inet_aton(ip.mask)) AS Subnet'),
                    DB::raw('NULL AS Manufacturer'),
                    'tc.CLIENTID AS ClientId',
                );
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
    public function getVMergedOcsDataV1Union1($clientId) {
        try {
            return DB::table("{$this->ocsDbName}accountinfo as ai")
                ->select(
                    'ai.TAG as Tag',
                    'h.IPADDR as IPAddress',
                    'n.MACADDR as MacAddress',
                    'n.IPMASK as Subnet',
                    'b.SMANUFACTURER as Manufacturer',
                    'tc.CLIENTID AS ClientId',
                )
                ->leftJoin("{$this->ocsDbName}bios as b", 'b.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
                ->leftJoin("{$this->ocsDbName}hardware as h", 'h.ID', '=', 'ai.HARDWARE_ID')
                ->leftJoin("{$this->ocsDbName}networks as n", 'n.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", function ($join) {
                    $join->on('ma.EntityId', '=', 'ai.HARDWARE_ID')
                        ->where(MA_STATUS, '=', ACTIVE)
                        ->where('ma.DataSourceId', '=', OCS_AGENT_SOURCE_ID);
                })
                ->leftJoin("{$this->ocsDbName}tag_client_link as tc", function ($join) {
                    $join->on('tc.TAG', '=', 'ai.TAG')
                        ->where('tc.STATUS', '=', 'Active');
                })
                ->whereNull('ma.MatchedAssetsId')
                ->where('n.MACADDR', 'REGEXP', MAC_ADDRESS_REGEX)
                ->where('n.MACADDR', 'NOT REGEXP', MAC_ADDRESS_SAME_OCTETS_REGEX)
                ->where('tc.CLIENTID', '=', $clientId);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public function getExistingMatchedAssets($entityIds, $itemTechIds, $clientId) {
        return DB::table("MatchedAssets")
            ->select('EntityId', 'ItemTechId', 'DataSourceId')
            ->where(function ($query) use ($entityIds, $itemTechIds) {
                $query->orWhereIn('EntityId', $entityIds)
                    ->orWhereIn('ItemTechId', $itemTechIds);
            })
            ->where('MatchedAssetsStatus', ACTIVE)
            ->where('ClientId', $clientId)
            ->get();
    }

    public function getDataSourceDetails($dataSourceId = null) {
        $response = DB::table('DataSource')
            ->when($dataSourceId, fn($q) => $q->where('DataSourceId', $dataSourceId))
            ->select("DataSourceId", "SourceName");
        return $dataSourceId ? $response->first() : $response->get();
    }

    public function getAADLogsData($data, $clientId) {
        return [
            'ClientId' => $clientId,
            'OCS_TAG' => $data->Tag,
            'OCS_HARDWARE_ID' => $data->HardwareId,
            'OCS_MacAddress' => $data->{$this->macAddress},
            'OCS_IPAddress' => $data->IPAddress,
            'OCS_SerialNumber' => $data->{$this->serialNumber},
            'OCS_HostName' => $data->{$this->hostName},
            'OCS_Type' => $data->EType,
            'OCS_EI' => $data->EntityId,
            'System_ItemTechId' => $data->ItemTechId,
            'System_MacAddress' => $data->{$this->macAddress},
            'System_SerialNumber' => $data->{$this->serialNumber},
            'System_HostName' => $data->{$this->hostName},
            'CreatedBy' => $data->UserId
        ];
    }

    public function getTechAttributeDetails($all = null) {
        $attributes = [
            $this->macAddress,
            $this->hostName,
            $this->serialNumber,
        ];
        return TechAttributes::when(!isset($all), fn($q) => $q->whereIn('AttributeName', $attributes))
            ->pluck('TechAttributesId', 'AttributeName');
    }

    public function getItemTechAttributesDetails($itemTechIds) {
        return TechAttributes::join('ItemTechAttributes as ita', 'ita.AttributeId', 'TechAttributes.TechAttributesId')
            ->whereIn('ItemTechId', $itemTechIds)
            ->select('ItemTechId', 'AttributeId', 'TechAttributeValue')
            ->get();
    }

    public function getTechnologyLogsArray($itemTech, $attributeName, $oldValue, $newValue, $comment = null, $updatedAt = null) {
        return [
            'ItemTechId' => $itemTech->ItemTechId,
            'AreaChanged' => $attributeName,
            'ItemTechStatus' => $itemTech->LifeCycleStatusId,
            'Comment' => $comment ?? $itemTech->Comment,
            'UpdatedBy' => $itemTech->UpdatedBy,
            'UpdatedAt' => $updatedAt ?? $itemTech->UpdatedAt,
            'OldValue' => $oldValue,
            'NewValue' => $newValue,
            'AssignedTo' => null,
            'Department' => null,
            'IsUpdate' => 1,
        ];
    }

    public function getMatchedAssetsArray(...$args) {
        return [
            'ClientId' => $args[0],
            'ItemTechId' => $args[1],
            'EntityId' => $args[2],
            'DataSourceId' => $args[3],
            'MatchType' => 'Matched',
            'MatchedAssetsStatus' => ACTIVE,
            'CreatedBy' => $args[4],
            'UpdatedBy' => $args[4]
        ];
    }

    public function processEntityIdsAndItemTechIds($data) {
        $itemTechIds = array_filter(array_column($data, 'ItemTechId'), fn($id) => hasValue($id));
        $entityIds = array_filter(array_column($data, 'EntityId'), fn($id) => hasValue($id));
        return ['entityIds' => $entityIds, 'itemTechIds' => $itemTechIds];
    }

    /**
     * Check if a value does NOT exist in the collection.
     * If not found returns true, false otherwise.
     */
    public function findOrError(&$results, $collection, $columnName, $value, $errorMessage) {
        $data = $collection->firstWhere($columnName, $value);
        if (!$data) {
            $this->getResultError($results, $errorMessage);
            return null;
        }
        return $data;
    }

    /**
     * Check if a value exists in the MatchedAssets table.
     * Returns true if found, false otherwise.
     */
    public function checkAssetAlreadyMatched(&$results, $collection, $entityId, $itemTechId, $dataSourceId) {
        $data = $collection->where('EntityId', $entityId)
            ->where('ItemTechId', $itemTechId)
            ->where('DataSourceId', $dataSourceId)
            ->isNotEmpty();
        if ($data) {
            $this->getResultError($results, "Asset already matched (EntityId: {$entityId}, ItemTechId: {$itemTechId}).");
            return true;
        }
        return null;
    }

    private function getResultError(&$results, $error) {
        $results[] = [
            "status" => "fail",
            "message" => $error
        ];
    }

    private function getSuccessResult(&$results, $entityId, $itemTechId) {
        $results[] = [
            "status" => "success",
            "message" => "Asset matched successfully (EntityId: {$entityId}, ItemTechId: {$itemTechId})."
        ];
    }

    private function getSuggestedMatchesMetaTable(array $columns = ['*']) {
        return SuggestedMatchesMetaData::where('ClientId', $this->clientId)
            ->when($columns, function ($query) use ($columns) {
                return $query->select($columns);
            });
    }

    private function getMatchedAssetsTable($clientId = null) {
        return DB::table(MATCHED_ASSETS_MA)
            ->when($clientId, fn($q) => $q->where('ClientId', $clientId));
    }

    private function getSuggestedMatchesTable($clientId) {
        return SuggestedMatchesData::where('SuggestedMatchesData.ClientId', $clientId);
    }

    private function getQueryFiltersByColumn($query, $req, $column, $requestKey) {
        if ($req->has($requestKey) && count($req->$requestKey)) {
            return $query->whereIn($column, $req->$requestKey);
        }
        return $query;
    }

    /**
     * Generates and returns all necessary folder paths for AiDentify file structure.
     * @return array
     */
    private function generateFolderPaths() {

        $parentFolderName = 'AiDentify';
        $defaultFolderName = 'DefaultFiles';
        $installerFolderName = 'Installer';
        $junkFileFolderName = 'JunkFiles';

        $defaultFolderPath = $this->getSpecificFolderPath($parentFolderName, $defaultFolderName);
        $installerFolderPath = $this->getSpecificFolderPath($parentFolderName, $defaultFolderName, $installerFolderName);
        $junkFolderPath = $this->getSpecificFolderPath($parentFolderName, $junkFileFolderName);

        return [
            'parentFolderName' => $parentFolderName,
            'defaultFolderName' => $defaultFolderName,
            'installerFolderName' => $installerFolderName,
            'junkFileFolderName' => $junkFileFolderName,
            'defaultFolderPath' => $defaultFolderPath,
            'installerFolderPath' => $installerFolderPath,
            'junkFolderPath' => $junkFolderPath,
            'localStorageFolderPath' => public_path('Aithentic-Agent')
        ];
    }

    private function getSpecificFolderPath(...$parts) {
        return implode('/', array_map(function ($part) {
            return $part;
        }, $parts));
    }

    private function generateLocalStorageFilePath($folderName, $extensionType) {
        $timestamp = Carbon::now()->timestamp;
        return sprintf(
            '%s/%s-%s.%s',
            $folderName,
            $this->clientId,
            $timestamp,
            $extensionType
        );
    }


    private function updateErrorLogs($message, $logChannel = 'app_logs') {
        Log::channel($logChannel)->error($message);
    }
}
