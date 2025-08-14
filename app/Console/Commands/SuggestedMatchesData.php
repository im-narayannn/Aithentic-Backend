<?php

namespace App\Console\Commands;

use App\Services\Traits\v8\ProjectConstantTrait;
use App\Services\Traits\v8\AADTrait;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Console\Command;
use Exception;

class SuggestedMatchesData extends Command {

    use AADTrait, ProjectConstantTrait;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:SuggestedMatchesData {userId?} {isManuallyRun?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = "Get latest suggested matches data and save into table";

    /**
     * Create a new command instance.
     *
     * @return void
     */
    protected $clientId;
    protected $userId = '';
    protected $macAddress;
    protected $serialNumber;
    protected $hostName;
    protected $clientStartTime;
    protected $lastRun = null;
    protected $metaData = null;

    public function __construct() {
        parent::__construct();
        $this->initializeConstants();
        $this->macAddress = MAC_ADDRESS;
        $this->serialNumber = SERIAL_NUMBER;
        $this->hostName = HOSTNAME;
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle() {
        $startTime = now('UTC');
        $executionResults = [];
        $this->logInfo('SuggestedMatchesData Command Started', ['StartTime' => $startTime]);

        $clientIds = $this->getClientIds();
        $this->logInfo('Fetched Client IDs', ['clientIds' => $clientIds->toArray()]);

        $clientIds->each(function ($clientId) use (&$executionResults) {
            $this->clientId = $clientId;
            $clientStartTime = now('UTC');
            $this->clientStartTime = $clientStartTime;
            $this->logInfo("Processing started for Client ID: $clientId", [
                'start_time' => $clientStartTime
            ]);

            try {
                // Check if the job is already running
                if ($this->checkIfJobIsRunning()) {
                    $this->logInfo("Job is already running for Client ID: $clientId");
                    return;
                }

                // Update the status of the job to IN_PROGRESS
                $this->updateMetaTable($clientId, IN_PROGRESS);

                // Get the meta data for the particular client
                $this->metaData = $this->getSuggestedMatchesMetaTable()->first('LastRunAt');
                $this->lastRun = $this->metaData ? $this->metaData->LastRunAt : null;

                // Fetch and save suggested matches data
                $updatedRecords = $this->getAndSaveSuggestedMatchesData($clientId);

                // Update the status of the job to Completed
                $this->updateMetaTable($clientId, COMPLETED, $clientStartTime);
                if ($this->argument('isManuallyRun') == 1) {
                    // Update the status of the job to Completed
                    $this->updateMetaTable($clientId, COMPLETED, $clientStartTime, true);
                }
            } catch (Exception $e) {
                $this->logError("Error processing Client ID: $clientId - {$e->getMessage()}");
                $this->updateMetaTable($clientId, FAILED);
                return;
            }

            $executionTime = $clientStartTime->diffInSeconds(now()) . ' seconds';
            $executionResults[] = [
                'ClientId' => $clientId,
                'UpdatedRecords' => $updatedRecords,
                'ExecutionTime' => $executionTime
            ];

            $this->logInfo("Processing completed for Client ID: $clientId", [
                'UpdatedRecords' => $updatedRecords,
                'ExecutionTime' => $executionTime
            ]);
        });

        $this->logInfo('SuggestedMatchesData Command Completed', [
            'TotalExecutionTime' => now()->diffInSeconds($startTime) . ' seconds',
            'ExecutionResults' => $executionResults
        ]);

        return 1;
    }

    private function logInfo($message, array $context = []) {
        Log::channel('suggested-matches')->info($message, $context);
    }

    private function logError($message) {
        Log::channel('suggested-matches')->error($message);
    }

    private function getClientIds() {
        $this->userId = $this->hasArgument('userId') ? $this->argument('userId') : null;
        if ($this->userId) {
            $clientId = DB::table('UserClientLink')
                ->where('UserId', $this->userId)
                ->value('ClientId');

            if ($clientId) {
                return collect([$clientId]);
            }
        }

        // fallback to all active client IDs
        return DB::table('Client')
            ->where('ClientStatus', ACTIVE)
            ->pluck('ClientId');
    }

    private function checkIfJobIsRunning() {
        return $this->getSuggestedMatchesMetaTable()
            ->where('JobStatus', IN_PROGRESS)
            ->where('UpdatedAt', '>=', now()->subHours(4)) // Check if the job is running within the last 4 hours
            ->exists();
    }

    private function updateMetaTable($clientId, $status, $time = null, $isManuallyRun = null) {
        $this->getSuggestedMatchesMetaTable()
            ->updateOrInsert(
                ['ClientId' => $clientId],
                array_merge(
                    ['JobStatus' => $status],
                    $time ? ['LastRunAt' => $time] : [],
                    $isManuallyRun ? ['ManuallyLastRunAt' => $time] : []
                )
            );
    }

    private function getAndSaveSuggestedMatchesData($clientId) {
        try {
            $this->clientId = $clientId;

            $agentInstalledCount = $this->getSuggestedMatchedData('ocsAgentQuery');
            $ipDiscoveryCount = $this->getSuggestedMatchedData('ipDiscoveryQuery');
            $snmpCount = $this->getSuggestedMatchedData('snmpDiscoveryQuery');
            $itemTechCount = 1;
        } catch (Exception $e) {
            $this->logError("Error in getAndSaveSuggestedMatchesData for ClientId - {$this->clientId}: {$e->getMessage()}");
            $this->updateMetaTable($clientId, FAILED);
            return 0;
        }
        return $agentInstalledCount + $ipDiscoveryCount + $snmpCount + $itemTechCount;
    }

    private function getSuggestedMatchedData($ocsModuleName) {
        $perPage = 500;
        $offset = 0;
        $totalCount = 0;
        do {
            // Fetch data from OCS
            $ocsQuery = $this->{$ocsModuleName}($perPage, $offset, $this->lastRun);

            // Delete all related records before saving new data
            $this->deleteAllExistingRecordsForOCS($ocsQuery->get());

            $ocsSubQuery1 = $this->filterBrandNameQuery($ocsQuery);
            $ocsSubQuery2 = $this->filterMatchedAssetsQuery($ocsSubQuery1);

            $techAttributeQuery = $this->techAttributeQuery();
            $mainQuery = $this->getOCSQuery3($ocsSubQuery2, $techAttributeQuery);

            $data = $this->getSuggestMatchesFilter($mainQuery);
            $this->saveSuggestedMatchedData($data);

            $offset = $offset + $perPage;
            $totalCount += $data->count();
            $this->logInfo("Processed {$ocsModuleName} {$perPage} records for Client ID {$this->clientId}, with a total of {$totalCount} records found.");
        } while ($ocsQuery->count() > 0);
        return $totalCount;
    }

    private function saveSuggestedMatchedData($data) {
        try {
            if ($data->isNotEmpty()) {
                $arrayData = collect($data)->map(function ($item) {
                    $itemArray = (array) $item;
                    $itemArray['UpdatedBy'] = $this->userId;
                    $itemArray['JobId'] = $this->metaData->JobId ?? 1;
                    return $itemArray;
                });

                $this->getSuggestedMatchesTable($this->clientId)
                    ->upsert(
                        $arrayData->toArray(),
                        ['EntityId', 'System_ItemTechId', 'DataSourceId'],
                        ['UpdatedBy' => $this->userId, 'UpdatedAt' => now('UTC')]
                    );
            }
        } catch (Exception $e) {
            $this->logError("Error in saveSuggestedMatchedData function for ClientId - {$this->clientId}: {$e->getMessage()}");
            $this->updateMetaTable($this->clientId, FAILED);
            return 0;
        }
    }

    private function deleteAllExistingRecordsForOCS($data) {
        if ($data->isEmpty()) {
            return;
        }

        $entityDataSourcePairs = $data
            ->map(fn($item) => [(int) $item->EntityId, (int) $item->DataSourceId])
            ->unique()
            ->values();

        if ($entityDataSourcePairs->isEmpty()) {
            return;
        }

        $pairPlaceholders = $entityDataSourcePairs->map(fn() => '(?, ?)')->implode(', ');
        $bindings = $entityDataSourcePairs->flatten()->all();

        $sql = "DELETE FROM SuggestedMatchesData WHERE (EntityId, DataSourceId) IN ($pairPlaceholders)";
        DB::statement($sql, $bindings);
    }

    private function deleteAllExistingRecordsForSystem($data): void {
        if ($data->isEmpty()) {
            return;
        }

        $itemTechIds = $data
            ->pluck('System_ItemTechId')
            ->unique()
            ->filter()
            ->values()
            ->all();

        if (empty($itemTechIds)) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($itemTechIds), '?'));
        $sql = "DELETE FROM SuggestedMatchesData WHERE System_ItemTechId IN ($placeholders)";

        DB::statement($sql, $itemTechIds);
    }

    private function filterBrandNameQuery($ocsAgentQuery) {
        return DB::table($ocsAgentQuery, 'OCS_SUB_QUERY_1')
            ->selectRaw("
                    OCS_SUB_QUERY_1.*,
                    COALESCE(
                        NULLIF((OCS_SUB_QUERY_1.OCS_Manufacturer1), ''),
                        mac.CompanyName,
                        mac1.CompanyName,
                        mac2.CompanyName,
                        NULL
                    ) AS OCS_Manufacturer2
                ")
            ->leftJoin("{$this->ocsDbName}MacAddresses as mac", function ($join) {
                $join->on(DB::raw("mac.MacAddress"), "=", DB::raw("CONCAT(SUBSTR(OCS_SUB_QUERY_1.MacAddress, 1, 13))"));
            })
            ->leftJoin("{$this->ocsDbName}MacAddresses as mac1", function ($join) {
                $join->on(DB::raw("mac1.MacAddress"), "=", DB::raw("CONCAT(SUBSTR(OCS_SUB_QUERY_1.MacAddress, 1, 11))"));
            })
            ->leftJoin("{$this->ocsDbName}MacAddresses as mac2", function ($join) {
                $join->on(DB::raw("mac2.MacAddress"), "=", DB::raw("CONCAT(SUBSTR(OCS_SUB_QUERY_1.MacAddress, 1, 8))"));
            });
    }

    private function filterMatchedAssetsQuery($query) {
        return DB::table($query, 'OCS_SUB_QUERY_2')
            ->select([
                'OCS_SUB_QUERY_2.*',
                DB::raw("COALESCE(bt.AithBrandName, OCS_Manufacturer2) as Manufacturer"),
                DB::raw("CASE WHEN ma.MatchedAssetsId IS NOT NULL AND OCS_SUB_QUERY_2.EntityId = OCS_SUB_QUERY_2.HardwareId THEN OCS_SUB_QUERY_2.HardwareId ELSE NULL END as InvalidEntityId")
            ])
            ->leftJoin("{$this->apiDbName}.BrandTranslationMain as bt", "OCS_Manufacturer2", "=", "bt.SrcBrandName")
            ->leftJoin("{$this->apiDbName}.MacAddress as mac", "mac.MacAddress", "=", "OCS_SUB_QUERY_2.MacAddress")
            ->leftJoin("{$this->apiDbName}.MacAddressItemTechLink as mail", "mail.MacAddressId", "=", "mac.MacAddressId")
            ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", function ($join) {
                $join->on("ma.EntityId", "=", "OCS_SUB_QUERY_2.EntityId")
                    ->whereColumn("ma.DataSourceId", "=", "OCS_SUB_QUERY_2.DataSourceId")
                    ->where(MA_STATUS, ACTIVE);

                $join->orWhere(function ($query) {
                    $query->on("ma.ItemTechId", "=", "mail.ItemTechId")
                        ->where(MA_STATUS, ACTIVE);
                });
            })
            ->whereNull("ma.MatchedAssetsId");
    }

    private function techAttributeQuery() {
        return DB::table("{$this->apiDbName}.TechAttributes as ta")
            ->selectRaw("
                    ita.ItemTechId AS ItemTechId,
                    TechAttributeValue AS SerialNumber
                ")
            ->join("{$this->apiDbName}.ItemTechAttributes as ita", "ita.AttributeId", "=", "ta.TechAttributesId")
            ->join("{$this->apiDbName}.ItemTech as it", "it.ItemTechId", "=", "ita.ItemTechId")
            ->where("it.ClientId", $this->clientId)
            ->where('it.ItemTechStatus', 'Active')
            ->where('AttributeName', $this->serialNumber);
    }

    private function getOCSQuery3($ocsSubQuery2, $techAttributeQuery) {
        return DB::table($ocsSubQuery2, 'OCS_SUB_QUERY')
            ->joinSub($techAttributeQuery, 'ita', function ($join) {
                $join->on('ita.SerialNumber', '=', 'OCS_SUB_QUERY.SerialNumber');
            })

            // Fetch matching MacAddress with OCS assets
            ->leftJoin("{$this->apiDbName}.MacAddress as mac", "mac.MacAddress", "=", "OCS_SUB_QUERY.MacAddress")
            ->leftJoin("{$this->apiDbName}.MacAddressItemTechLink as mail", "mail.MacAddressId", "=", "mac.MacAddressId")

            // Join with ItemTech table if any condition matches
            ->join("{$this->apiDbName}.ItemTech as it", function ($join) {
                $join->on('it.ItemTechId', '=', 'ita.ItemTechId')
                    ->orOn('it.ItemTechId', '=', 'mail.ItemTechId');
            })

            // Fetch ItemTech related details
            ->leftJoin("{$this->apiDbName}.Brand as b", "b.BrandId", "=", "it.BrandId")
            ->leftJoin("{$this->apiDbName}.BrandProductMaster as bpm", "bpm.BrandProductId", "=", "it.BrandProductId")
            ->leftJoin("{$this->apiDbName}.AddressBook as ab", "ab.AddressBookId", "=", "it.AddressBookId")
            ->leftJoin("{$this->apiDbName}.LocationType as lt", "lt.LocationTypeId", "=", "ab.LocationTypeId")
            ->leftJoin("{$this->apiDbName}.Department as d", "d.DepartmentId", "=", "it.DepartmentId")
            ->leftJoin("{$this->apiDbName}.v_ItemAssigned as assign", "assign.ItemAssignedId", "=", "it.ItemAssignedId")

            ->leftJoin("{$this->apiDbName}.MatchedAssets as ma1", function ($join) {
                $join->on("ma1.ItemTechId", "=", "it.ItemTechId")
                    ->orOn("ma1.ItemTechId", "=", "mail.ItemTechId")
                    ->where("ma1.MatchedAssetsStatus", "Active");
            })

            ->where('it.ClientId', $this->clientId)
            ->where('it.ItemTechStatus', 'Active')
            ->whereNull("ma1.MatchedAssetsId")
            ->where('ab.DeletedAt', null)
            ->whereNull("OCS_SUB_QUERY.InvalidEntityId")
            ->select([
                'OCS_SUB_QUERY.HardwareId as Source_HardwareId',
                'OCS_SUB_QUERY.Tag as Source_Tag',
                'OCS_SUB_QUERY.ConnectedUser as Source_ConnectedUser',
                'OCS_SUB_QUERY.HostName as Source_HostName',
                'OCS_SUB_QUERY.IPAddress as Source_IpAddress',
                'OCS_SUB_QUERY.MacAddress as Source_MacAddress',
                'OCS_SUB_QUERY.Subnet as Source_Subnet',
                'OCS_SUB_QUERY.AgentInstalled as AgentInstalled',
                'OCS_SUB_QUERY.ipId as Source_ipId',
                'OCS_SUB_QUERY.snmpId as Source_snmpId',
                'OCS_SUB_QUERY.ProductDescription as Source_ProductDescription',
                'OCS_SUB_QUERY.DefaultName as Source_DefaultName',
                'OCS_SUB_QUERY.SerialNumber as Source_SerialNumber',
                'OCS_SUB_QUERY.Manufacturer as Source_Manufacturer',
                'OCS_SUB_QUERY.ClientId as Source_ClientId',
                DB::raw("COALESCE(OCS_SUB_QUERY.Manufacturer, 'Unknown') as Source_Brand"),
                'OCS_SUB_QUERY.EntityId as EntityId',
                'OCS_SUB_QUERY.DataSourceId as DataSourceId',
                'it.ItemTechId as System_ItemTechId',
                'b.BrandName as System_Brand',
                'bpm.ProductId as System_ProductId',
                'bpm.ProductDescription as System_ProductDescription',
                'it.AssetId as System_AssetId',
                'it.AddressBookId as System_AddressBookId',
                'lt.LocationTypeName as System_LocationName',
                'd.DepartmentName as System_DepartmentName',
                'assign.AssignedName as System_AssignedName',
                'it.ClientId as ClientId',
                DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Mac Address' AND ItemTechId = it.ItemTechId) as System_MacAddress"),
                DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Serial Number' AND ItemTechId = it.ItemTechId) as System_SerialNumber"),
                DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = '{$this->hostName}' AND ItemTechId = it.ItemTechId) as System_HostName")
            ]);
    }

    private function getSuggestMatchesFilter($query) {
        $data = DB::table($query, 'MainQuery1')
            ->selectRaw(
                "
                    MainQuery1.*,
                    CASE WHEN (System_MacAddress = Source_MacAddress AND System_SerialNumber = Source_SerialNumber AND System_Brand = Source_Manufacturer AND System_HostName = Source_HostName AND (System_MacAddress != '' AND System_SerialNumber != '' AND System_HostName != '')) THEN 'All condition exists'
                    WHEN (System_SerialNumber = Source_SerialNumber AND System_Brand = Source_Manufacturer AND System_HostName = Source_HostName AND (System_SerialNumber != '' AND System_HostName != '') AND (System_MacAddress IS NULL OR System_MacAddress = '' OR Source_MacAddress IS NULL OR Source_MacAddress = '')) THEN 'SerialNumber & HostName'
                    WHEN (System_SerialNumber = Source_SerialNumber AND System_Brand = Source_Manufacturer AND System_MacAddress = Source_MacAddress AND System_SerialNumber != '' AND System_MacAddress != '' AND (System_HostName IS NULL OR System_HostName = '' OR Source_HostName IS NULL OR Source_HostName = '')) THEN 'MacAddress & SerialNumber'
                    WHEN (System_SerialNumber = Source_SerialNumber AND System_Brand = Source_Manufacturer AND System_SerialNumber != '' AND (System_MacAddress IS NULL OR System_MacAddress = '' OR Source_MacAddress IS NULL OR Source_MacAddress = '') AND (System_HostName IS NULL OR System_HostName = '' OR Source_HostName IS NULL OR Source_HostName = '')) THEN 'SerialNumber & Brand'
                    WHEN (System_MacAddress = Source_MacAddress AND System_HostName = Source_HostName AND System_MacAddress != '' AND Source_MacAddress != '' AND System_HostName != '' AND Source_HostName != '' AND (System_Brand IS NULL OR System_Brand = '' OR Source_Manufacturer IS NULL OR Source_Manufacturer = '' OR System_Brand = Source_Manufacturer) AND (System_SerialNumber IS NULL OR System_SerialNumber = '' OR Source_SerialNumber IS NULL OR Source_SerialNumber = '')) THEN 'MacAddress and HostName'
                    WHEN (System_MacAddress = Source_MacAddress AND System_MacAddress != '' AND Source_MacAddress != '' AND (System_Brand IS NULL OR System_Brand = '' OR Source_Manufacturer IS NULL OR Source_Manufacturer = '' OR System_Brand = Source_Manufacturer) AND (System_SerialNumber IS NULL OR System_SerialNumber = '' OR Source_SerialNumber IS NULL OR Source_SerialNumber = '') AND (System_HostName IS NULL OR System_HostName = '' OR Source_HostName IS NULL OR Source_HostName = '')) THEN 'MacAddress' ELSE NULL END as MatchingType"
            )
            ->havingRaw('MatchingType IS NOT NULL');
        return DB::table($data, 'MainQuery')
            ->selectRaw("
                    MAX(Source_HardwareId) as Source_HardwareId,
                    MAX(Source_Tag) as Source_Tag,
                    MAX(Source_ConnectedUser) as Source_ConnectedUser,
                    MAX(Source_HostName) as Source_HostName,
                    MAX(Source_IpAddress) as Source_IpAddress,
                    MAX(Source_MacAddress) as Source_MacAddress,
                    MAX(Source_Subnet) as Source_Subnet,
                    MAX(AgentInstalled) as AgentInstalled,
                    MAX(Source_ProductDescription) as Source_ProductDescription,
                    MAX(Source_DefaultName) as Source_DefaultName,
                    MAX(Source_SerialNumber) as Source_SerialNumber,
                    MAX(Source_Manufacturer) as Source_Manufacturer,
                    MAX(Source_Brand) as Source_Brand,
                    MAX(EntityId) as EntityId,
                    MAX(DataSourceId) as DataSourceId,
                    System_ItemTechId,
                    MAX(System_Brand) as System_Brand,
                    MAX(System_ProductId) as System_ProductId,
                    MAX(System_ProductDescription) as System_ProductDescription,
                    MAX(System_AssetId) as System_AssetId,
                    MAX(System_LocationName) as System_LocationName,
                    MAX(System_DepartmentName) as System_DepartmentName,
                    MAX(System_AssignedName) as System_AssignedName,
                    MAX(ClientId) as ClientId,
                    MAX(System_MacAddress) as System_MacAddress,
                    MAX(System_SerialNumber) as System_SerialNumber,
                    MAX(System_HostName) as System_HostName,
                    MAX(MatchingType) as MatchingType
            ")
            ->groupByRaw('System_ItemTechId')
            ->havingRaw("COUNT(DISTINCT EntityId) = 1 AND COUNT(DISTINCT DataSourceId) = 1")
            ->get();
    }

    public function getSuggestedMatchedDataFromItemTech() {
        $perPage = 500;
        $offset = 0;
        $totalCount = 0;
        try {
            do {
                $itemTechQuery = $this->itemTechQuery($perPage, $offset);
                $this->deleteAllExistingRecordsForSystem($itemTechQuery->get());
                $itemTechJoinWithOCSQuery = $this->itemTechJoinWithOCS($itemTechQuery);
                $this->saveSuggestedMatchedData($itemTechQuery);
                $offset = $offset + $perPage;
                $totalCount = $itemTechQuery->count();
            } while ($itemTechQuery->count() > 0);
        } catch (Exception $e) {
            $this->logError("Error in getSuggestedMatchedDataFromItemTech for ClientId - {$this->clientId}: {$e->getMessage()}");
            $this->updateMetaTable($this->clientId, FAILED);
            return 0;
        }
        return $totalCount;
    }

    private function itemTechQuery() {
        return DB::table("{$this->apiDbName}.ItemTech as it")
            ->join("{$this->apiDbName}.Brand as b", "b.BrandId", "=", "it.BrandId")
            ->join("{$this->apiDbName}.BrandProductMaster as bpm", "bpm.BrandProductId", "=", "it.BrandProductId")
            ->join("{$this->apiDbName}.AddressBook as ab", "ab.AddressBookId", "=", "it.AddressBookId")
            ->join("{$this->apiDbName}.LocationType as lt", "lt.LocationTypeId", "=", "ab.LocationTypeId")
            ->join("{$this->apiDbName}.Department as d", "d.DepartmentId", "=", "it.DepartmentId")
            ->join("{$this->apiDbName}.v_ItemAssigned as assign", "assign.ItemAssignedId", "=", "it.ItemAssignedId")
            ->leftJoin("{$this->apiDbName}.MatchedAssets as ma1", function ($join) {
                $join->on("ma1.ItemTechId", "=", "it.ItemTechId")
                    ->where("ma1.MatchedAssetsStatus", "Active");
            })
            ->where('it.ClientId', $this->clientId)
            ->where('it.ItemTechStatus', 'Active')
            ->whereNull("ma1.MatchedAssetsId")
            ->where('ab.DeletedAt', null)
            ->when(hasValue($this->lastRun), fn($q) => $q->where('it.UpdatedAt', '>=', $this->lastRun))
            ->select([
                'it.ItemTechId as System_ItemTechId',
                'b.BrandId as System_BrandId',
                'b.BrandName as System_Brand',
                'bpm.ProductId as System_ProductId',
                'bpm.ProductDescription as System_ProductDescription',
                'it.AssetId as System_AssetId',
                'it.DepartmentId as System_DepartmentId',
                'it.AddressBookId as System_AddressBookId',
                'lt.LocationTypeName as System_LocationName',
                'd.DepartmentName as System_DepartmentName',
                'assign.AssignedName as System_AssignedName',
                'it.ClientId as ClientId',
                DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Mac Address' AND ItemTechId = it.ItemTechId) as System_MacAddress"),
                DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Serial Number' AND ItemTechId = it.ItemTechId) as System_SerialNumber"),
                DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Computer/Host Name' AND ItemTechId = it.ItemTechId) as System_HostName")
            ]);
    }

    private function itemTechJoinWithOCS($query) {
        $ocsSubquery = DB::table("{$this->ocsDbName}accountinfo as ai")
            ->leftJoin("{$this->ocsDbName}bios as b", 'b.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
            ->leftJoin("{$this->ocsDbName}networks as n", 'n.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
            ->select(
                'ai.HARDWARE_ID',
                'b.SSN as OCS_SerialNumber',
                'n.MACADDR as OCS_MacAddress'
            );
        return DB::table($query, 'itemTech')
            ->joinSub($ocsSubquery, 'ocs', function ($join) {
                $join->on(function ($q) {
                    $q->on('ocs.OCS_MacAddress', '=', 'System_MacAddress')
                        ->orOn('ocs.OCS_SerialNumber', '=', 'System_SerialNumber');
                });
            });
    }

    private function itemTechJoinWithOCSData($query) {
        $query = DB::table($query, 'q2')
            ->selectRaw("
                q1.*,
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
            ->leftJoin("{$this->ocsDbName}networks as n", "n.HARDWARE_ID", "=", "q2.HARDWARE_ID")
            ->leftJoin("{$this->ocsDbName}bios as b", "b.HARDWARE_ID", "=", "q2.HARDWARE_ID")
            ->leftJoin("{$this->ocsDbName}hardware as h", "h.ID", "=", "q2.HARDWARE_ID")
            ->where(macAddressFilter('n.MACADDR'));

        $query = $this->tagClientLinkJoin($query, 'ai.TAG');
        $query = $this->filterByClientId($query, 'tcl.CLIENTID');
        return $query;
    }
}
