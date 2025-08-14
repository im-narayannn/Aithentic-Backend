<?php

namespace App\Services\Traits\v7;

use App\Models\Company\Company;
use App\Models\Permission\ClientUserModulePermission;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Illuminate\Support\Facades\DB;

/**
 * @SuppressWarnings("php:S112")
 */
trait TechnologyTrait {
    // Generates the raw SQL query for fetching detailed item technology data.
    private static function getItemTechRawQuery() {
        return "(
            select
                distinct
                `it`.`ClientId` AS `ClientId`,
                `it`.`ItemTechId` AS `ItemTechId`,
                `it`.`GroupName` AS `Item`,
                `it`.`BrandName` AS `Brand`,
                `it`.`DepartmentName` AS `Department`,
                `mas`.`ProductId` AS `ProductId`,
                `mas`.`ProductDescription` AS `ProductDescription`,
                `mas`.`EndOfLife` AS `EndOfLife`,
                `it`.`ItemTechStatus` AS `ItemTechStatus`,
                `it`.`LifeCycleStatusName` AS `Status`,
                `a`.`LocationReference` AS `LocationID`,
                `it`.`AssignedName` AS `AssignID`,
                `ty`.`LocationTypeName` AS `LocationName`,
                `it`.`SupplierId` AS `SupplierId`,
                `com1`.`CompanyName` AS `SupplierName`,
                `it`.`SupportPartnerId` AS `SupportPartnerId`,
                `com2`.`CompanyName` AS `SupportPartnerName`,
                `it`.`TechGroupId` AS `TechGroupId`,
                `it`.`GroupName` AS `GroupName`,
                `it`.`TechTypesId` AS `TechTypesId`,
                `it`.`TechType` AS `TechType`,
                `it`.`CreatedAt` AS `CreatedAt`,
                `it`.`UpdatedAt` AS `UpdatedAt`,
                `it`.`BrandId` AS `BrandId`,
                `it`.`AssetId` AS `AssetId`,
                `iatt`.`TechAttributeValue` AS `TechAttributeValue`,
                `iatt`.`AttributeId` AS `AttributeId`,
                `tatt`.`AttributeName` AS `AttributeName`,
                `it`.`PurchaseDt` AS `PurchaseDt`,
                `it`.`WarrantyEndDt` AS `WarrantyEndDt`,
                `it`.`ItemAssignedUserId` AS `ItemAssignedUserId`,
                `it`.`ItemAssignedId` AS `ItemAssignedId`,
                `ai`.`TAG` AS `Agent`,
                `tc`.`RenewalDate`
            from ((((((((((`v_ItemTech` `it`
                join `TechCostItemTechLink` `tci`
                    on((`tci`.`ItemTechId` = `it`.`ItemTechId`)))
                join `TechCost` `tc`
                    on((`tc`.`TechCostId` = `tci`.`TechCostId`)))
                join `BrandProductMaster` `mas`
                    on((`it`.`BrandProductId` = `mas`.`BrandProductId`))))
                join `AddressBook` `a`
                    on((`a`.`AddressBookId` = `it`.`AddressBookId`)))
                join `LocationType` `ty`
                    on((`a`.`LocationTypeId` = `ty`.`LocationTypeId`)))
                left join `Company` `com1`
                    on(((`com1`.`CompanyId` = `it`.`SupplierId`)
                        and (`com1`.`CompanyStatus` in ('Active','Invited')))))
                left join `Company` `com2`
                    on(((`com2`.`CompanyId` = `it`.`SupportPartnerId`)
                        and (`com2`.`CompanyStatus` in ('Active','Invited')))))
                left join (
                    `ItemTechAttributes` `iatt`
                        join `TechAttributes` `tatt`
                            on(((`tatt`.`TechAttributesId` = `iatt`.`AttributeId`)
                            and (`tatt`.`AttributeName` in ('Serial No.','Serial Number'))
                            and (`tatt`.`TechAttributesStatus` = 1))))
                    on((`iatt`.`ItemTechId` = `it`.`ItemTechId`)))
                left join (
                    select ".config('database.connections.mysql_ocs.database').".`matched_assets`.`ITEMTECHID` AS `ITEMTECHID`,
                            ".config('database.connections.mysql_ocs.database').".`matched_assets`.`HARDWARE_ID` AS `HARDWARE_ID`,
                            ".config('database.connections.mysql_ocs.database').".`matched_assets`.`STATUS` AS `STATUS`,
                            row_number() OVER (
                                PARTITION BY ".config('database.connections.mysql_ocs.database').".`matched_assets`.`ITEMTECHID`
                            ) AS `rn`
                    from ".config('database.connections.mysql_ocs.database').".`matched_assets`
                ) `ma`
                on(((`ma`.`ITEMTECHID` = `it`.`ItemTechId`)
                    and (`ma`.`STATUS` = 'Active')
                    and (`ma`.`rn` = 1))))
                left join ".config('database.connections.mysql_ocs.database').".`accountinfo` `ai`
                    on((`ma`.`HARDWARE_ID` = `ai`.`HARDWARE_ID`))
                order by `it`.`ItemTechId`
        ) as vd";
    }

    private static function getClientId($req) {
        return property_exists($req, 'Export') && $req->Export ? $req->ClientId : auth('api')->user()->userClientLink->ClientId;
    }

    private static function getUserRole($userId) {
        return UserRoleLink::where('UserId', $userId)->first()->RoleId;
    }

    private static function getSearchItemAssignedId($req) {
        if (isset($req->searchUserId) && $req->searchUserId != '') {
            return ItemAssigned::where('UserId', $req->searchUserId)->value('ItemAssignedId') ?? '';
        }
        return isset($req->searchItemAssignedId) && $req->searchItemAssignedId != '' ? $req->searchItemAssignedId : '';
    }

    private static function applyClientPermissions($query, $clientId, $permission) {
        return $query->when(
            $clientId != ADMIN_CLIENT_ID ||
            !$permission ||
            ($permission && $permission->Access != ClientUserModulePermission::ACTION),
            fn($q) => $q->where('vd.ClientId', $clientId)
        );
    }

    private static function filterDiscoveredAssets($query, $req) {
        return $query->where('Agent', $req->fetchOnlyDiscoverdAssets == '1' ? '!=' : '=', null);
    }

    private static function filterGroupName($query, $req) {
        if (property_exists($req, 'WithoutChildGroup') && $req->WithoutChildGroup) {
            $query->whereIn('Item', $req->GroupName);
        } else {
            $hierarchy = DB::table('v_screen_1_Technology_SubGroups')
                ->where('GroupName', $req->GroupName)
                ->first()->display_hierarchy;
            $query->whereIn('vd.TechGroupId', explode('/', $hierarchy));
        }
    }

    private static function filterByUserRole($query, $req) {
        $role = UserRoleLink::where('UserId', $req->UserId)->first()->RoleId;
        if ($role === UserRole::ASSET_USER) {
            $query->where('ItemAssignedUserId', $req->UserId);
        }
    }

    private static function filterParentChild($query, $req) {
        $childIds = DB::table('ItemTechHierarchy')
            ->where('ItemTechParentId', $req->ParentOrChildId)
            ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
            ->pluck('ItemTechChildId')
            ->toArray();
        $query->where('vd.ItemTechId', '<>', $req->ParentOrChildId)
            ->whereNotIn('vd.ItemTechId', $childIds);
    }

    private static function filterManufacturer($query, $req) {
        $brands = Company::whereIn('CompanyName', $req->Manufacturer)
            ->join('CompanyBrand as cb', 'cb.CompanyId', '=', 'Company.CompanyId')
            ->join(BRAND_ALIAS, 'b.BrandId', '=', 'cb.BrandId')
            ->pluck('b.BrandName')
            ->toArray();
        $query->whereIn('Brand', $brands);
    }

    private static function filterStatusNames($query, $req) {
        if ($req->isRemovedAssets) {
            $query->whereIn(
                DB::raw("CASE WHEN vd.ItemTechStatus = 'Deleted' THEN 'Removed' ELSE vd.ItemTechStatus END"),
                $req->StatusNames
            );
        } else {
            $query->whereIn('vd.Status', $req->StatusNames);
        }
    }

    private static function applyKeyFilters($query, $req) {
        $keyFilters = $req->KeyFilters;

        if (count($keyFilters['Dates'])) {
            self::applyDateFilters($query, $keyFilters['Dates']);
        }

        if (count($keyFilters['Finance'])) {
            self::applyFinanceFilters($query, $keyFilters['Finance'], $req);
        }

        if (count($keyFilters['Partner'])) {
            self::applyPartnerFilters($query, $keyFilters['Partner'], $req);
        }

        if (count($keyFilters['AssetDetails'])) {
            self::applyAssetDetailsFilters($query, $keyFilters['AssetDetails']);
        }

        return $query;
    }

    private static function applyDateFilters($query, $dates) {
        $dates = array_filter($dates, fn($date) => $date !== 'NonActiveAssetsInFy' && $date !== 'ActiveAssetsOutFy');

        if (in_array('NonActiveAssetsInFy', $dates)) {
            $query->leftJoin('v_tmp', 'v_tmp.ItemTechId', '=', 'vd.ItemTechId')
                ->whereNotNull('v_tmp.fy_in_not_active');
        } elseif (in_array('ActiveAssetsOutFy', $dates)) {
            $query->leftJoin('v_tmp', 'v_tmp.ItemTechId', '=', 'vd.ItemTechId')
                ->whereNotNull('v_tmp.fy_out_active');
        } else {
            $query;
        }
        $query->whereNull($dates);
    }

    private static function applyFinanceFilters($query, $financeFilters, $req) {
        $financeFilters = array_filter($financeFilters, fn($f) => $f !== 'ExpenseType' && $f !== 'BudgetPaymentValue');

        if (in_array('ExpenseType', $financeFilters)) {
            $query->leftJoin('TechCostAttribute as tca', 'tca.TechCostId', '=', 'tc.TechCostId')
                ->leftJoin('CostTypeAttribute as ct', 'tca.CostTypeAttributeId', '=', 'ct.CostTypeAttributeId')
                ->where(function ($q) {
                    $q->whereNull('ct.CostTypeAttributeName')
                    ->orWhere(function ($q) {
                        $q->where('ct.CostTypeAttributeName', 'ExpenseType')
                            ->whereNull('tca.CostTypeAttributeValue');
                    });
                });
        }

        if (in_array('BudgetPaymentValue', $financeFilters)) {
            if (property_exists($req, 'WithKeyFilters') && in_array('Finance', $req->WithKeyFilters)) {
                $query->whereNotNull('tc.BudgetPaymentValue');
            } else {
                $query->whereNull('tc.BudgetPaymentValue');
            }
        }

        if (property_exists($req, 'WithKeyFilters') && in_array('Finance', $req->WithKeyFilters)) {
            $query->whereNotNull($financeFilters);
        } else {
            $query->whereNull($financeFilters);
        }
    }

    private static function applyPartnerFilters($query, $partnerFilters, $req) {
        $query->where('vd.TechTypesId', '<>', ItemTech::FREEWARE);

        if (property_exists($req, 'WithKeyFilters') && in_array('Partner', $req->WithKeyFilters)) {
            $query->whereNotNull($partnerFilters);
        } else {
            $query->whereNull($partnerFilters);
        }
    }

    private static function applyAssetDetailsFilters($query, $assetDetailsFilters) {
        if (in_array('SerialNumber', $assetDetailsFilters)) {
            $attributes = DB::table('TechGroup_TechType_Link as ttl')
                ->join('TechGroup_TypeTechAttributeLink as tt', 'tt.TechGroupTypeId', '=', 'ttl.TechGroup_TechType_LinkId')
                ->join(TECHATTRIBUTES_ALIAS, 'ta.TechAttributesId', '=', 'tt.TechAttributeId')
                ->where('ta.AttributeName', 'Serial Number')
                ->select('ta.TechAttributesId', 'ttl.TechTypesId')
                ->get()->toArray();

            $defaultAttributes = DB::table('TechTypeTechAttributeLink as ttl')
                ->join(TECHATTRIBUTES_ALIAS, 'ta.TechAttributesId', '=', 'ttl.TechAttributeId')
                ->where('ta.AttributeName', 'Serial Number')
                ->select('ta.TechAttributesId', 'ttl.TechTypesId')
                ->get()->toArray();

            $attributes = array_merge($attributes, $defaultAttributes);

            $items = ItemTech::leftJoin(ITEMTECHATTRIBUTES_ALIAS, function ($join) use ($attributes) {
                $join->on('ita.ItemTechId', '=', 'ItemTech.ItemTechId')
                    ->whereIn('ita.AttributeId', array_map(fn($el) => $el->TechAttributesId, $attributes));
            })->whereIn('ItemTech.TechTypesId', array_map(fn($el) => $el->TechTypesId, $attributes))
                ->where(function ($q) {
                    $q->whereNull('ita.TechAttributeValue')
                    ->orWhere('ita.TechAttributeValue', '');
                })
                ->pluck('ItemTech.ItemTechId');

            $query->whereIn('vd.ItemTechId', $items);
        }
    }

    /**
     * Build search query string from input parameters
     */
    private static function buildSearchQuery($req)
    {
        $model = $req->Model ? trim(cleanString($req->Model)) : null;
        $capacity = $req->Capacity ? trim(cleanString($req->Capacity)) : null;
        $processor = $req->Processor ? trim(cleanString($req->Processor)) : null;
        $searchInput = $req->SearchInput ? trim($req->SearchInput) : null;

        if (!$model && !$capacity && !$processor && !$searchInput) {
            return null;
        }

        return ($model ? $model . ' ' : '') .
            ($capacity ? $capacity . ' ' : '') .
            ($processor ? $processor . ' ' : '') .
            ($searchInput ?: '');
    }

    /**
     * Build filter array for query
     */
    private static function buildFilters($req, $clientId)
    {
        $filterArray = [
            ["terms" => ["ClientId" => [$clientId, ADMIN_CLIENT_ID]]],
            ["term" => ["ProductStatus.keyword" => "Active"]],
            ["term" => ["TechGroupStatus.keyword" => "Active"]]
        ];

        if ($req->filled('BrandId')) {
            $filterArray[] = ["term" => ["BrandId" => $req->BrandId]];
        }

        if ($req->filled('TechGroupId')) {
            $techIdsFilterArray = self::getTechGroupHierarchyFilters($req->TechGroupId);
            if (!empty($techIdsFilterArray)) {
                $filterArray[] = [
                    "bool" => [
                        "should" => $techIdsFilterArray,
                        "minimum_should_match" => 1
                    ]
                ];
            }
        }

        if ($req->filled('TechTypeId')) {
            $filterArray[] = ["term" => ["TechTypesId" => $req->TechTypeId]];
        }

        if ($req->filled('BrandProductId')) {
            $filterArray[] = ["term" => ["BrandProductId" => $req->BrandProductId]];
        }

        return $filterArray;
    }

    /**
     * Get TechGroup hierarchy filters
     */
    private static function getTechGroupHierarchyFilters($techGroupId)
    {
        $techHierarchy = DB::table('v_screen_1_Technology_SubGroups')
            ->where('TechGroupId', $techGroupId)
            ->first();

        if (!$techHierarchy) {
            return [];
        }

        $techHierarchyIds = explode('/', $techHierarchy->display_hierarchy);
        return array_map(function ($value) {
            return ["term" => ["TechGroupId" => $value]];
        }, $techHierarchyIds);
    }

    /**
     * Get filtered sort if provided
     */
    private static function getFilteredSort($req)
    {
        $filteredSort = [];
        if ($req->has('Sort')) {
            $filteredSort = array_filter($req->Sort, function ($value) {
                return $value !== null;
            });
        }
        return $filteredSort;
    }

    /**
     * Build query body for OpenSearch
     */
    private static function buildQueryBody($filterArray, $searchQuery, $records, $from, $filteredSort)
    {
        $searchInput = $searchQuery ? "*" . $searchQuery . "*" : null;
        $searchQueryArray = $searchInput ? self::buildSearchQueryArray($searchInput) : [];

        $queryBody = [
            'from' => $from,
            'size' => $records,
            "query" => [
                "bool" => [
                    "filter" => $filterArray
                ]
            ]
        ];

        if (!empty($searchQueryArray)) {
            $queryBody['query']['bool']['should'] = $searchQueryArray;
            $queryBody['query']['bool']['minimum_should_match'] = 1;
            $queryBody['min_score'] = 1;
        }

        if (!empty($filteredSort)) {
            $sort = getSorting($filteredSort, 'ProductId', 'asc');
            $queryBody['sort'] = [
                [$sort['Column'] . ".keyword" => ["order" => $sort['Value']]]
            ];
        }

        return $queryBody;
    }

    /**
     * Build search query array for OpenSearch
     */
    private static function buildSearchQueryArray($searchInput)
    {
        return [
            [
                "multi_match" => [
                    "query" => $searchInput,
                    "fields" => ["ProductId^2", "ProductDescription", "ProductFeatures"],
                    "type" => "phrase_prefix",
                    "operator" => "AND",
                    "boost" => 4
                ]
            ],
            [
                "multi_match" => [
                    "query" => $searchInput,
                    "fields" => ["ProductId^2", "ProductDescription", "ProductFeatures"],
                    "type" => "cross_fields",
                    "operator" => "AND",
                    "boost" => 4
                ]
            ],
            [
                "multi_match" => [
                    "query" => $searchInput,
                    "fields" => ["ProductId^2", "ProductDescription", "ProductFeatures"],
                    "type" => "most_fields",
                    "operator" => "OR",
                    "boost" => 4,
                    "fuzziness" => "Auto"
                ]
            ],
            ["match" => ["ProductDescription.ngram" => ["query" => $searchInput]]],
            ["match" => ["ProductId.ngram" => ["query" => $searchInput, "boost" => 2]]],
            ["match" => ["ProductFeatures.ngram" => ["query" => $searchInput]]]
        ];
    }

    /**
     * Get total count of filtered products
     */
    private static function getTotalCount($client, $indexName, $queryBody)
    {
        unset($queryBody['from'], $queryBody['size'], $queryBody['min_score'], $queryBody['sort']);
        $count = $client->count([
            'index' => $indexName,
            'body' => $queryBody
        ]);
        return $count['count'] ?? 0;
    }

    /**
     * Format response for product list dropdown
     */
    private static function formatResponse($response, $totalCount)
    {
        $data = [];
        if (!empty($response['hits']['hits'])) {
            foreach ($response['hits']['hits'] as $product) {
                $data[] = $product['_source'];
            }
        }

        $responseData = new \stdClass;
        $responseData->data = $data;
        $responseData->total = $totalCount;

        return $responseData;
    }

}
