<?php

namespace App\Services\v8;

use App\Models\Technology\ItemTech;
use Exception;
use Illuminate\Support\Facades\DB;

/**
 * @SuppressWarnings("php:S112")
 */
class SoftwareMonitorService {

    protected $ocsDbName;
    protected $apiDbName;
    protected $ocsInternalDbName;

    public function __construct() {
        $this->ocsDbName = config('database.connections.mysql_ocs.database');
        $this->ocsInternalDbName = config('database.connections.mysql_internal_ocs.database');
        $this->apiDbName = config('database.connections.mysql.database');
    }

    public function getCveReporting($request) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId ?? $request->ClientId;
            $groupedCveQuery = "
                SELECT
                    cve.HARDWARE_ID,
                    COALESCE(MAX(b.BrandName), cve.PUBLISHER) AS BrandName,
                    cve.SOFTWARE_NAME,
                    cve.HARDWARE_NAME,
                    MAX(CAST(cve.CVSS AS DECIMAL(10,2))) as MaxCVSS
                FROM {$this->ocsInternalDbName}.cve_search_computer AS cve
                LEFT JOIN {$this->apiDbName}.SoftwareNameTranslation AS snt
                    ON snt.ScrName = cve.SOFTWARE_NAME
                LEFT JOIN {$this->apiDbName}.BrandProductMaster AS bpm
                    ON snt.TranslationName = bpm.ProductId
                LEFT JOIN {$this->apiDbName}.Brand AS b
                    ON b.BrandId = bpm.BrandId
                INNER JOIN {$this->ocsDbName}.accountinfo AS ai
                    ON cve.HARDWARE_ID = ai.HARDWARE_ID
                INNER JOIN {$this->ocsDbName}.tag_client_link AS tcl
                    ON tcl.TAG = ai.TAG
                WHERE tcl.CLIENTID = {$clientId}
                GROUP BY HARDWARE_ID, cve.PUBLISHER, SOFTWARE_NAME, cve.HARDWARE_NAME
            ";
            $data = DB::table(DB::raw("({$groupedCveQuery}) as cve"))
                ->selectRaw(
                    'BrandName,
                    GROUP_CONCAT(DISTINCT SOFTWARE_NAME) as SoftwareNames,
                    GROUP_CONCAT(DISTINCT HARDWARE_NAME) as DeviceNames,
                    COUNT(DISTINCT HARDWARE_ID) as InstalledDevices,
                    FLOOR(MaxCVSS) as MaxCVSS'
                )
                ->groupBy('BrandName', 'MaxCVSS') // Group by PUBLISHER and CVSS
                ->orderBy('MaxCVSS', 'desc')
                ->get();
            $count = $data->count();
            $minorCount = $data->where('MaxCVSS', '<', 7)->count();
            $majorCount = $data->where('MaxCVSS', '>=', 7)->where('MaxCVSS', '<', 9)->count();
            $cirticalCount = $data->where('MaxCVSS', '>=', 9)->count();
            return [
                'data' => $data,
                'issueData' => [
                    'issueFound' => $count,
                    'minor' => $minorCount,
                    'major' => $majorCount,
                    'critical' => $cirticalCount
                ]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getInstalledDevices($request) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $groupedCveQuery = "
                SELECT
                    cve.HARDWARE_ID,
                    h.NAME as HardwareName,
                    COALESCE(MAX(b.BrandName), cve.PUBLISHER) AS BrandName,
                    cve.SOFTWARE_NAME,
                    FLOOR(MAX(CAST(cve.CVSS AS DECIMAL(10,2)))) as MaxCVSS
                FROM {$this->ocsInternalDbName}.cve_search_computer AS cve
                LEFT JOIN {$this->apiDbName}.SoftwareNameTranslation AS snt
                    ON snt.ScrName = cve.SOFTWARE_NAME
                LEFT JOIN {$this->apiDbName}.BrandProductMaster AS bpm
                    ON snt.TranslationName = bpm.ProductId
                LEFT JOIN {$this->apiDbName}.Brand AS b
                    ON b.BrandId = bpm.BrandId
                INNER JOIN {$this->ocsDbName}.accountinfo AS ai
                    ON cve.HARDWARE_ID = ai.HARDWARE_ID
                INNER JOIN {$this->ocsDbName}.hardware AS h
                    ON h.ID = ai.HARDWARE_ID
                INNER JOIN {$this->ocsDbName}.tag_client_link AS tcl
                    ON tcl.TAG = ai.TAG
                WHERE tcl.CLIENTID = {$clientId}
                GROUP BY HARDWARE_ID, h.NAME, cve.PUBLISHER, SOFTWARE_NAME
            ";
            return DB::table(DB::raw("({$groupedCveQuery}) as cve"))
                ->selectRaw(
                    'HardwareName,
                    BrandName,
                    GROUP_CONCAT(DISTINCT SOFTWARE_NAME) as SoftwareNames,
                    FLOOR(MaxCVSS) as MaxCVSS'
                )
                ->where('BrandName', $request->Publisher)
                ->where('MaxCVSS', $request->CVSS)
                ->groupBy('HardwareName', 'BrandName', 'MaxCVSS')
                ->orderBy('MaxCVSS', 'desc')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getLicenseUsage($type, $listing = false) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $hardwareIds = $this->getHardwareIds($clientId);

            // Define having condition and percentage calculation based on type
            $havingCondition = $type === 'overused' ?
                'COUNT(DISTINCT CASE
                            WHEN ith.ItemTechParentId IS NOT NULL AND parent_it.TechTypesId IN (1, 5) THEN ith.ItemTechParentId
                            WHEN ith.ItemTechParentId IS NULL AND ma.ItemTechId IS NOT NULL AND NOT EXISTS (
                                SELECT 1
                                FROM ItemTechHierarchy AS ith2
                                WHERE ith2.ItemTechChildId = it.ItemTechId AND ith2.ItemTechParentId IS NOT NULL
                            ) THEN s2.HARDWARE_ID
                            ELSE NULL
                        END) > MaxContracted' :
                'COUNT(DISTINCT CASE
                            WHEN ith.ItemTechParentId IS NOT NULL AND parent_it.TechTypesId IN (1, 5) THEN ith.ItemTechParentId
                            WHEN ith.ItemTechParentId IS NULL AND ma.ItemTechId IS NOT NULL AND NOT EXISTS (
                                SELECT 1
                                FROM ItemTechHierarchy AS ith2
                                WHERE ith2.ItemTechChildId = it.ItemTechId AND ith2.ItemTechParentId IS NOT NULL
                            ) THEN s2.HARDWARE_ID
                            ELSE NULL
                        END) < MaxContracted';
            $percentageFormula = $type === 'overused'
                ? '(SUM(InstalledDevices) - SUM(MaxContracted)) / SUM(MaxContracted) * 100'
                : 'SUM(InstalledDevices) / SUM(MaxContracted) * 100';

            $data = DB::connection()->query()->fromSub(function ($query) use ($clientId, $hardwareIds, $havingCondition) {
                $query->from('ItemTech as it')
                    ->leftJoin(MATCHED_ASSETS_MA, function ($join) {
                        $join->on('it.ItemTechId', '=', 'ma.ItemTechId')
                            ->where(function ($query) {
                                $query->where('DataSourceId', OCS_SOFTWARE_SOURCE_ID)
                                    ->where(MA_STATUS, ACTIVE);
                            });
                    })
                    ->leftJoin($this->ocsDbName . '.software_link as sl', 'sl.ID', '=', 'ma.EntityId')
                    ->leftJoin($this->ocsDbName . '.software as s2', function ($join) use ($hardwareIds) {
                        $join->on('s2.NAME_ID', '=', 'sl.NAME_ID')
                            ->whereIn('s2.HARDWARE_ID', $hardwareIds);
                    })
                    ->join('ItemTechHierarchy as ith', function ($join) {
                        $join->on('ith.ItemTechChildId', '=', 'it.ItemTechId')
                            ->where('ItemTechHierarchyStatus', ItemTech::ACTIVE);
                    })
                    ->leftJoin('ItemTech as parent_it', 'parent_it.ItemTechId', '=', 'ith.ItemTechParentId')
                    ->join('TechCostItemTechLink as tcit', 'tcit.ItemTechId', '=', 'it.ItemTechId')
                    ->join(TECH_COST_ALIAS, 'tcit.TechCostId', '=', 'tc.TechCostId')
                    ->join('Brand as b', 'b.BrandId', '=', 'it.BrandId')
                    ->where('it.ClientId', $clientId)
                    ->where('it.ItemTechStatus', ItemTech::ACTIVE)
                    ->where('it.TechTypesId', ItemTech::LICENSE)
                    ->whereNotIn('it.LifeCycleStatusId', fetchNonActiveLifeCycleStatusIds())
                    ->whereExists(function ($subquery) {
                        $subquery->select(DB::raw(1))
                            ->from('TechCostAttribute as tca')
                            ->join('CostTypeAttribute as cta', 'tca.CostTypeAttributeId', '=', 'cta.CostTypeAttributeId')
                            ->where('cta.CostTypeAttributeName', 'Chargeable basis')
                            ->where('tca.CostTypeAttributeValue', 'User')
                            ->whereColumn('tca.TechCostId', 'tc.TechCostId');
                    })
                    ->selectRaw('
                        it.ItemTechId,
                        b.BrandName,
                        tc.BudgetPaymentValue,
                        COUNT(DISTINCT CASE
                            WHEN ith.ItemTechParentId IS NOT NULL AND parent_it.TechTypesId IN (1, 5) THEN ith.ItemTechParentId
                            WHEN ith.ItemTechParentId IS NULL AND ma.ItemTechId IS NOT NULL AND NOT EXISTS (
                                SELECT 1
                                FROM ItemTechHierarchy AS ith2
                                WHERE ith2.ItemTechChildId = it.ItemTechId AND ith2.ItemTechParentId IS NOT NULL
                            ) THEN s2.HARDWARE_ID
                            ELSE NULL
                        END) as InstalledDevices,
                        (Case
                            WHEN
                                (tc.RenewalDate > NOW()
                                AND tc.RenewalDate <= DATE_ADD(NOW(), INTERVAL 3 MONTH))
                            THEN 1
                            ELSE 0
                        END) as IsRenewal,
                        tc.RenewalDate,
                        (select tca.CostTypeAttributeValue from TechCostAttribute as tca
                            join CostTypeAttribute cta on tca.CostTypeAttributeId = cta.CostTypeAttributeId
                            where CostTypeAttributeName = ? and TechCostId = tc.TechCostId) as MaxContracted
                    ', ['Max Contracted'])
                    ->groupBy('it.ItemTechId', 'b.BrandName', 'tc.BudgetPaymentValue', 'IsRenewal', 'tc.RenewalDate', 'MaxContracted')
                    ->havingRaw("MaxContracted > 0")
                    ->havingRaw($havingCondition);
            }, 'it');

            if ($listing) {
                return $data;
            }
            $data = $data->selectRaw("
                BrandName,
                group_concat(ItemTechId) as ItemTechIds,
                SUM(IsRenewal) as RenewalCount,
                SUM(BudgetPaymentValue) as BudgetPaymentValue,
                SUM(InstalledDevices) as TotalInstalledDevices,
                SUM(MaxContracted) as TotalMaxContracted,
                ROUND($percentageFormula, 2) as UsagePercentage
            ")
            ->groupBy('BrandName')
            ->get();

            return $this->processLicenseUsageResults($data, $type);

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getHardwareIds($clientId) {
        return DB::table($this->ocsDbName . '.tag_client_link as tcl')
                ->join($this->ocsDbName . '.accountinfo as ai', 'ai.TAG', '=', 'tcl.TAG')
                ->join($this->ocsDbName . '.hardware as h', 'h.ID', '=', 'ai.HARDWARE_ID')
                ->where('tcl.CLIENTID', $clientId)
                ->distinct()
                ->pluck('h.ID')->toArray();
    }

    private function processLicenseUsageResults($data, $type) {
        $totalBudget = numberToShortString($data->sum('BudgetPaymentValue'));
        $value = (float)$data->sum('TotalInstalledDevices');
        $total = (float)$data->sum('TotalMaxContracted');
        if ($value && $total) {
            $averageUsage = round(($value / $total) * 100) . '%';
        } else {
            $averageUsage = '0%';
        }
        $upcomingRenewals = $data->sum('RenewalCount');

        // ✅ Sort the data collection by UsagePercentage in ascending order
        $sortedData = $data->sortBy(function ($item) use ($type) {
            return $type === 'overused'
                ? (($item->TotalInstalledDevices - $item->TotalMaxContracted) / $item->TotalMaxContracted) * 100
                : ($item->TotalInstalledDevices / $item->TotalMaxContracted) * 100;
        }, SORT_REGULAR, $type === 'overused');

        $chartData = [];
        $tooltipData = [];

        foreach ($sortedData as $item) {
            if ($type === 'overused') {
                $chartData[] = [
                    $item->BrandName,
                    floatval($item->BudgetPaymentValue),
                    100,
                    $item->UsagePercentage
                ];
            } else {
                $chartData[] = [
                    $item->BrandName,
                    floatval($item->BudgetPaymentValue),
                    $item->UsagePercentage
                ];
            }
            $tooltipData[] = [
                'ItemTechIds' => explode(',', $item->ItemTechIds),
                'BrandName' => $item->BrandName,
                'Allowance' => $item->TotalMaxContracted,
                'CurrentUsage' => (int) $item->TotalInstalledDevices,
                'Budget' => floatval($item->BudgetPaymentValue)
            ];
        }

        return [
            'chartData' => $chartData,
            'tooltipData' => $tooltipData,
            'totalBudget' => $totalBudget,
            'averageUsage' => $averageUsage,
            'upcomingRenewals' => $upcomingRenewals
        ];
    }

    public function getSofwareObsolescence($request) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId ?? $request->ClientId;
            $hardwareIds = $this->getHardwareIds($clientId);

            $data = DB::connection()->query()->fromSub(function ($query) use ($clientId, $hardwareIds) {
                $query->from('ItemTech as it')
                    ->leftJoin(MATCHED_ASSETS_MA, function ($join) {
                        $join->on('it.ItemTechId', '=', 'ma.ItemTechId')
                            ->where(function ($query) {
                                $query->where('DataSourceId', OCS_SOFTWARE_SOURCE_ID)
                                    ->where(MA_STATUS, ACTIVE);
                            });
                    })
                    ->leftJoin($this->ocsDbName . '.software_link as sl', 'sl.ID', '=', 'ma.EntityId')
                    ->leftJoin($this->ocsDbName . '.software_name as sn', 'sn.ID', '=', 'sl.NAME_ID')
                    ->leftJoin($this->ocsDbName . '.software as s2', function ($join) use ($hardwareIds) {
                        $join->on('s2.NAME_ID', '=', 'sl.NAME_ID')
                            ->whereIn('s2.HARDWARE_ID', $hardwareIds);
                    })
                    ->join('ItemTechHierarchy as ith', function ($join) {
                        $join->on('ith.ItemTechChildId', '=', 'it.ItemTechId')
                            ->where('ItemTechHierarchyStatus', ItemTech::ACTIVE);
                    })
                    ->leftJoin('ItemTech as parent_it', 'parent_it.ItemTechId', '=', 'ith.ItemTechParentId')
                    ->join('TechCostItemTechLink as tcit', 'tcit.ItemTechId', '=', 'it.ItemTechId')
                    ->join(TECH_COST_ALIAS, 'tcit.TechCostId', '=', 'tc.TechCostId')
                    ->join('Brand as b', 'b.BrandId', '=', 'it.BrandId')
                    ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                    ->whereNotNull('EndOfLife')
                    ->where('it.ClientId', $clientId)
                    ->where('it.ItemTechStatus', ItemTech::ACTIVE)
                    ->where('it.TechTypesId', ItemTech::LICENSE)
                    ->whereNotIn('it.LifeCycleStatusId', fetchNonActiveLifeCycleStatusIds())
                    ->selectRaw('
                        it.ItemTechId,
                        b.BrandId,
                        b.BrandName,
                        tc.BudgetPaymentValue,
                        EndOfLife,
                        ProductId as SoftwareName,
                        COUNT(DISTINCT CASE
                            WHEN ith.ItemTechParentId IS NOT NULL AND parent_it.TechTypesId IN (1, 5) THEN ith.ItemTechParentId
                            WHEN ith.ItemTechParentId IS NULL AND ma.ItemTechId IS NOT NULL AND NOT EXISTS (
                                SELECT 1
                                FROM ItemTechHierarchy AS ith2
                                WHERE ith2.ItemTechChildId = it.ItemTechId AND ith2.ItemTechParentId IS NOT NULL
                            ) THEN s2.HARDWARE_ID
                            ELSE NULL
                        END) as InstalledDevices')
                    ->groupBy('it.ItemTechId', 'b.BrandId', 'b.BrandName', 'tc.BudgetPaymentValue', 'EndOfLife', 'NAME');
            }, 'it');

            if (isset($request->BrandId) && $request->BrandId) {
                if ($request->Type === 'expired') {
                    $data = $data->where('EndOfLife', '<', now());
                } else {
                    $data = $data->where('EndOfLife', '>=', now())
                        ->whereBetween('EndOfLife', [now(), now()->addMonths(3)]);
                }
                $data = $data->where('BrandId', $request->BrandId)
                            ->orderBy('EndOfLife', 'ASC')->get();

                return $data;
            } elseif (isset($request->Export) && $request->Export) {
                $expiredAssetsQuery = clone $data;
                $expiredAssets = $expiredAssetsQuery->where('EndOfLife', '<', now())
                                    ->orderBy('EndOfLife', 'ASC')->get();

                $upcomingAssetsQuery = clone $data;
                $upcomingAssets = $upcomingAssetsQuery->whereBetween('EndOfLife', [now(), now()->addMonths(3)])
                                    ->orderBy('EndOfLife', 'ASC')->get();
                return [
                    'expired' => $expiredAssets,
                    'upcoming' => $upcomingAssets
                ];
            } else {
                $data = $data->orderBy('EndOfLife', 'ASC')->get();
            }

            $now = now();
            $threeMonthsLater = $now->copy()->addMonths(3);

            $expiredAssetsQuery = clone $data;
            $expiredAssetsQuery = $expiredAssetsQuery->where('EndOfLife', '<', now());

            $upcomingAssetsQuery = clone $data;
            $upcomingAssetsQuery = $upcomingAssetsQuery->whereBetween('EndOfLife', [now(), now()->addMonths(3)]);


            $expiredCount = $data->where('EndOfLife', '<', now())->count();
            $expiredAssets = $data->filter(function ($item)  use ($now) {
                return $item->EndOfLife < $now;
            })->groupBy('BrandName')->map(function ($group) {
                return [
                    'BrandId' => $group->first()->BrandId,
                    'BrandName' => $group->first()->BrandName,
                    'InstalledDevices' => $group->sum('InstalledDevices'),
                    'BudgetPaymentValue' => numberToShortString($group->sum('BudgetPaymentValue')),
                    'AssetCount' => $group->count('ItemTechId'),
                ];
            })->values();

            $upcomingCount = $data->where('EndOfLife', '>=', now())
                ->whereBetween('EndOfLife', [
                    now(), now()->addMonths(3)
                ])->count();
            $upcomingAssets = $data->filter(function ($item)  use ($now, $threeMonthsLater) {
                return $item->EndOfLife >= $now && $item->EndOfLife <= $threeMonthsLater;
            })->groupBy('BrandName')->map(function ($group) {
                return [
                    'BrandId' => $group->first()->BrandId,
                    'BrandName' => $group->first()->BrandName,
                    'InstalledDevices' => $group->sum('InstalledDevices'),
                    'BudgetPaymentValue' => numberToShortString($group->sum('BudgetPaymentValue')),
                    'AssetCount' => $group->count('ItemTechId'),
                ];
            })->values();

            return [
                'expired' => [
                    'count' => $expiredCount,
                    'assets' => $expiredAssets
                ],
                'upcoming' => [
                    'count' => $upcomingCount,
                    'assets' => $upcomingAssets
                ]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getTechListing($request) {
        try {
            // Build the query
            $sort = getSorting($request->Sort, 'Brand', 'asc');
            $orderClause = $sort['Column'] . ' ' . $sort['Value'];
            $itemTechIds = $request->ItemTechIds;
            if($request->ChartName == 'overused') {
                $query = $this->getLicenseUsage('overused', true);
                return $this->getLicenseUsageTechListing($request, $query, $orderClause);
            } elseif($request->ChartName == 'underused') {
                $query = $this->getLicenseUsage('underused', true);
                return $this->getLicenseUsageTechListing($request, $query, $orderClause);
            } else {
                $itemTechIds = $request->ItemTechIds;
            }
            return DB::table(V_ITEM_TECH_ALIAS)
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->leftJoin('TechCostItemTechLink as tci', 'tci.ItemTechId', '=', 'it.ItemTechId')
                ->leftJoin(TECH_COST_ALIAS, 'tci.TechCostId', '=', 'tc.TechCostId')
                ->when(
                    isset($request->SearchInput),
                    fn ($q) => $q->where(fn ($q) => $q->where('BrandName', 'like', "%{$request->SearchInput}%")
                        ->orWhere('bpm.ProductId', 'like', "%{$request->SearchInput}%")
                        ->orWhere('AssignedName', 'like', "%{$request->SearchInput}%")
                        ->orWhere('AssetId', 'like', "%{$request->SearchInput}%"))
                )
                ->whereIn('it.ItemTechId', $itemTechIds)
                ->when($request->Renewal, fn ($q) => $q->where('tc.RenewalDate', '>', now())
                    ->where('tc.RenewalDate', '<=', now()->addMonths(3)))
                ->select([
                    'it.ClientId',
                    'it.ItemTechId',
                    'it.GroupName as Item',
                    'it.BrandName as Brand',
                    'bpm.ProductDescription',
                    'it.LifeCycleStatusName as Status',
                    'it.ItemTechStatus',
                    'lt.LocationTypeName as LocationId',
                    'bpm.EndOfLife',
                    'tc.RenewalDate',
                    'tc.BudgetPaymentValue',
                    'it.WarrantyEndDt',
                    'it.AssignedName as AssignId',
                    'bpm.ProductId',
                    'it.AssetId',
                    'it.BrandId'
                ])->orderByRaw($orderClause)
                ->paginate($request->PerPage ?? ItemTech::PAGE_COUNT_10);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public function getLicenseUsageTechListing($request, $query, $orderClause) {
        try {
            $itemTechIds = $request->ItemTechIds;

            $percentageFormula = $request->ChartName === 'overused'
                ? '((SUM(InstalledDevices) - SUM(MaxContracted)) / SUM(MaxContracted) * 100) + 100'
                : 'SUM(InstalledDevices) / SUM(MaxContracted) * 100';
            return DB::table(DB::raw("({$query->toSql()}) as raw_query"))
                ->mergeBindings($query)
                ->join(V_ITEM_TECH_ALIAS, 'it.ItemTechId', '=', 'raw_query.ItemTechId')
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->when(
                    isset($request->SearchInput),
                    fn ($q) => $q->where(fn ($q) => $q->where('it.BrandName', 'like', "%{$request->SearchInput}%")
                        ->orWhere('bpm.ProductId', 'like', "%{$request->SearchInput}%")
                        ->orWhere('AssignedName', 'like', "%{$request->SearchInput}%")
                        ->orWhere('AssetId', 'like', "%{$request->SearchInput}%"))
                )
                ->when($request->Renewal, fn ($q) => $q->where('raw_query.RenewalDate', '>', now())
                    ->where('raw_query.RenewalDate', '<=', now()->addMonths(3)))
                ->when(count($itemTechIds), fn ($q) => $q->whereIn('it.ItemTechId', $itemTechIds))
                ->select([
                    'it.ClientId',
                    'it.ItemTechId',
                    'it.GroupName as Item',
                    'it.BrandName as Brand',
                    'bpm.ProductDescription',
                    'it.LifeCycleStatusName as Status',
                    'it.ItemTechStatus',
                    'lt.LocationTypeName as LocationId',
                    'bpm.EndOfLife',
                    'raw_query.RenewalDate',
                    'raw_query.BudgetPaymentValue',
                    'it.WarrantyEndDt',
                    'it.AssignedName as AssignId',
                    'bpm.ProductId',
                    'it.AssetId',
                    'it.BrandId',
                    DB::raw("ROUND({$percentageFormula}, 2) as Percentage")
                ])->orderByRaw($orderClause)
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16')
                ->paginate($request->PerPage ?? ItemTech::PAGE_COUNT_10);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
}
