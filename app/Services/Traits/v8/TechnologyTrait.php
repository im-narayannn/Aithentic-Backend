<?php

namespace App\Services\Traits\v8;

use App\Services\v8\Constants\FilterConditions;
use App\Models\Company\Company;
use App\Models\Permission\ClientUserModulePermission;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\v8\Filters\AdvancedFilterFactory;
use Illuminate\Support\Facades\Log;

/**
 * @SuppressWarnings("php:S112")
 */
trait TechnologyTrait {

    /**
     * Applies filters based on AG Grid's filter model.
     * This function processes the provided filters and modifies the query accordingly.
     * It checks for text and date filters, applying the appropriate conditions.
     *
     */
    private static function applyAdvancedFilters($request, $query)
    {
        try {
            foreach ($request->filterModel as $column => $filter) {
                if (self::isMultiFilter($filter)) {
                    $query->where(function ($q) use ($filter, $column) {
                        self::applyMultiFilter($q, $filter['filterModels'], $column, $filter['operator'] ?? 'OR');
                    });
                } else {
                    $convertedFilter = self::convertToFilterModel($filter);
                    self::applyFilterModel($query, $convertedFilter, $column);
                }
            }

            return $query;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private static function applyAdvancedFiltersWithoutRequestObject($filterModel, $query)
    {
        try {
            foreach ($filterModel as $column => $filter) {
                if (self::isMultiFilter($filter)) {
                    $query->where(function ($q) use ($filter, $column) {
                        self::applyMultiFilter($q, $filter['filterModels'], $column, $filter['operator'] ?? 'OR');
                    });
                }
            }

            return $query;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private static function isMultiFilter($filter): bool
    {
        return $filter['filterType'] === 'multi' && isset($filter['filterModels']);
    }

    private static function applyMultiFilter($query, $filterModels, $column, $operator)
    {
        $first = true;

        foreach ($filterModels as $filterModel) {
            if ($filterModel === null) {
                continue;
            }

            if ($first) {
                self::applyFilterModel($query, $filterModel, $column);
                $first = false;
            } else {
                self::applyFilterModel($query, $filterModel, $column, $operator);
            }
        }
    }

    private static function convertToFilterModel($filter) {
        if ($filter['filterType'] === 'text') {
            if (isset($filter['type']) && isset($filter['filter'])) {
                // Convert simple filter
                return [
                    'filterType' => 'text',
                    'type' => $filter['type'],
                    'filter' => $filter['filter']
                ];
            } elseif (isset($filter['conditions'])) {
                // Convert complex filter
                return [
                    'filterType' => 'text',
                    'operator' => $filter['operator'] ?? 'AND',
                    'conditions' => $filter['conditions']
                ];
            }
        }
        return $filter;
    }

    private static function applyFilterModel($query, $filterModel, $column, $operator = 'AND')
    {
        $result = null;

        try {
            $filter = AdvancedFilterFactory::create($filterModel['filterType']);
            $result = $filter->apply($query, $column, $filterModel, $operator);
        } catch (\InvalidArgumentException $e) {
            // Fallback to legacy filter handling for backward compatibility
            switch ($filterModel['filterType']) {
                case 'text':
                    $result = self::applyTextFilter($query, $filterModel, $column, $operator);
                    break;
                case 'date':
                    $result = self::applyDateFilter($query, $filterModel, $column, $operator);
                    break;
                case 'set':
                    $result = self::applySetFilter($query, $filterModel, $column, $operator);
                    break;
                case 'number':
                    $result = self::applyNumberFilter($query, $filterModel, $column, $operator);
                    break;
                default:
                    throw $e;
            }
        }

        return $result;
    }


    private static function applyDateFilter($query, $filterModel, $column, $operator = 'AND')
    {
        if (!isset($filterModel['type']) || !isset($filterModel['dateFrom'])) {
            return $query;
        }

        $dateFrom = Carbon::parse($filterModel['dateFrom']);
        $result = $query;  // Start with the initial query.

        switch ($filterModel['type']) {
            case FilterConditions::EQUALS:
                $result = $result->whereDate($column, '=', $dateFrom->startOfDay()->format(Y_M_D_H_I_S), $operator);
                break;

            case FilterConditions::IN_RANGE:
                $start = $dateFrom->startOfDay()->format(Y_M_D_H_I_S);
                $end = isset($filterModel['dateTo'])
                    ? Carbon::parse($filterModel['dateTo'])->endOfDay()->format(Y_M_D_H_I_S)
                    : null;

                if ($end) {
                    $result = $result->whereBetween($column, [$start, $end], $operator);
                } else {
                    $result = $result->whereDate($column, '>=', $start, $operator);
                }
                break;

            case FilterConditions::LESS_THAN:
                $result = $result->whereDate($column, '<', $dateFrom->format(Y_M_D_H_I_S), $operator);
                break;

            case FilterConditions::GREATER_THAN:
                $result = $result->whereDate($column, '>', $dateFrom->format(Y_M_D_H_I_S), $operator);
                break;

            default:
                // In case an unsupported or unrecognized filter type is provided, return the query as-is.
                // This ensures no unexpected behavior.
                break;
        }

        return $result;  // Return the accumulated result
    }

    private static function applyTextFilter($query, $condition, $column, $operator = 'AND') {
        try {
            // Handle notEqual case which is not in the original switch
            if (isset($condition['type']) && $condition['type'] === 'notEqual') {
                $query->where($column, '!=', $condition['filter'], $operator);
                return $query;
            }
            switch ($condition['type']) {
                case FilterConditions::CONTAINS:
                    $query->where($column, 'LIKE', '%' . $condition['filter'] . '%', $operator);
                    break;
                case FilterConditions::NOT_CONTAINS:
                    $query->where($column, 'NOT LIKE', '%' . $condition['filter'] . '%', $operator);
                    break;
                case FilterConditions::EQUALS:
                    if($condition['filterType'] === 'text') {
                        $query->where($column, '=', $condition['filter'], $operator);
                    } else {
                        $dateFrom = Carbon::parse($condition['dateFrom'])->startOfDay()->format(Y_M_D_H_I_S);
                        $query->whereDate($column, '=', $dateFrom, $operator);
                    }
                    break;
                case FilterConditions::NOT_EQUALS:
                    $query->where($column, '!=', $condition['filter'], $operator);
                    break;
                case FilterConditions::STARTS_WITH:
                    $query->where($column, 'LIKE', $condition['filter'] . '%', $operator);
                    break;
                case FilterConditions::ENDS_WITH:
                    $query->where($column, 'LIKE', '%' . $condition['filter'], $operator);
                    break;
                case FilterConditions::BLANK:
                    $query->whereNull($column, $operator);
                    break;
                case FilterConditions::NOT_BLANK:
                    $query->whereNotNull($column, $operator);
                    break;
                case FilterConditions::IN_RANGE:
                    // Parse the dates from the condition
                    $dateFrom = Carbon::parse($condition['dateFrom'])->startOfDay()->format(Y_M_D_H_I_S);
                    $dateTo = isset($condition['dateTo'])
                    ? Carbon::parse($condition['dateTo'])->endOfDay()->format(Y_M_D_H_I_S)
                    : null;
                    $query->whereBetween($column, [$dateFrom, $dateTo], $operator);
                    break;
                case FilterConditions::LESS_THAN:
                    $dateFrom = Carbon::parse($condition['dateFrom'])->format(Y_M_D_H_I_S);
                    $query->whereDate($column, '<', $dateFrom, $operator);
                    break;
                case FilterConditions::GREATER_THAN:
                    $dateFrom = Carbon::parse($condition['dateFrom'])->format(Y_M_D_H_I_S);
                    $query->whereDate($column, '>', $dateFrom, $operator);
                    break;
                default:
                    $query;
            }
            return $query;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function applySetFilter($query, $filterModel, $column, $operator = 'AND')
    {
        if (isset($filterModel['values']) && is_array($filterModel['values'])) {
            if (empty($filterModel['values'])) {
                // Empty set means "is null" or "is blank"
                $query->whereNull($column, $operator);
            } else {
                $query->whereIn($column, $filterModel['values'], $operator);
            }
        }
        return $query;
    }

    // Extracted method for sorting logic
    private static function applySorting($query, $req) {
        $isExportAll = !property_exists($req, 'sortModel') &&
                   (property_exists($req, 'Export')
                   ? ($req->Export && $req->All)
                   : true);

        if ($isExportAll) {
            $req->Sort = (array)$req->Sort;
            $sort = getSorting($req->Sort, 'Brand', 'asc');
            if (property_exists($req, 'isRemovedAssets') && $req->isRemovedAssets && $sort['Column'] == 'Status') {
                $sort['Column'] = "ItemTechStatus";
            }
        }

        if (isset($req->sortModel) && count($req->sortModel)) {
            foreach ($req->sortModel as $sort) {
                $query = $query->orderBy($sort['colId'], $sort['sort']);
            }
        } else {
            $query = $query->orderBy($sort['Column'] ?? 'Brand', $sort['Value'] ?? 'asc');
        }
        return $query;
    }

    // Extracted method for sorting logic
    private static function applySortingWithoutRequest($query, $sortModel = null) {
        if (isset($sortModel) && count($sortModel)) {
            foreach ($sortModel as $sort) {
                $query = $query->orderBy($sort['colId'], $sort['sort']);
            }
        }
        return $query;
    }

    private static function addfilter($query, $req, $itemIds) {
        try {
            $clientId = self::getClientId($req);
            $role = self::getUserRole($req->UserId);
            $searchItemAssignedId = self::getSearchItemAssignedId($req);

            $permission = ClientUserModulePermission::where(
                [
                    'UserRoleId' => $role,
                    'ModulePermissionId' => ClientUserModulePermission::TECHHNOLOGY
                ]
            )->first();

            $query = self::applyBasicFilters($query, $req, $itemIds, $clientId, $permission, $searchItemAssignedId);
            $query = self::applyAdvanceFilters($query, $req);

            return $query;
        } catch (\Exception $e) {
            throw new \Exception($e); //NOSONAR
        }
    }

    private static function applyBasicFilters($query, $req, $itemIds, $clientId, $permission, $searchItemAssignedId) {
        return $query
            ->when($req->ItemTechStatus, fn($q) => $q->whereNotIn('vd.ItemTechStatus', $req->ItemTechStatus))
            ->when(count($itemIds) > 0, fn($q) => $q->whereIn('vd.ItemTechId', array_keys((array)$itemIds)))
            ->when(count($itemIds) === 0, fn($q) => self::applyClientPermissions($q, $clientId, $permission))
            ->when(property_exists($req, 'ItemTechId'), fn($q) => $q->where('vd.ItemTechId', $req->ItemTechId))
            ->when(
                property_exists($req, 'SearchInput'),
                fn($q) => $q->where(fn($q) => $q->where('Brand', 'like', "%{$req->SearchInput}%")
                    ->orWhere('vd.ProductId', 'like', "%{$req->SearchInput}%")
                    ->orWhere('AssignID', 'like', "%{$req->SearchInput}%")
                    ->orWhere('AssetId', 'like', "%{$req->SearchInput}%")
                    ->orWhere('vd.ProductDescription', 'like', "%{$req->SearchInput}%")
                    ->orWhere(SERIALNUMBER, 'like', "%{$req->SearchInput}%")
                    ->orWhere(PRODUCT_VERSION, 'like', "%{$req->SearchInput}%"))
            )
            ->when($searchItemAssignedId != '', fn($q) => $q->where('ItemAssignId', $searchItemAssignedId));
    }

    private static function applyAdvanceFilters($query, $req) {
        return $query
            ->when(isset($req->fetchOnlyDiscoverdAssets), fn($q) => self::filterDiscoveredAssets($q, $req))
            ->when(property_exists($req, 'GroupName') && $req->GroupName, fn($q) => self::filterGroupName($q, $req))
            ->when(property_exists($req, 'UserId'), fn($q) => self::filterByUserRole($q, $req))
            ->when(property_exists($req, 'ParentOrChildId'), fn($q) => self::filterParentChild($q, $req))
            ->when(property_exists($req, 'TechTypes') && count($req->TechTypes), fn($q) => $q->whereIn('vd.TechType', $req->TechTypes))
            ->when(property_exists($req, 'Suppliers') && count($req->Suppliers), fn($q) => $q->whereIn('vd.SupplierName', $req->Suppliers))
            ->when(property_exists($req, 'Manufacturer') && count($req->Manufacturer), fn($q) => self::filterManufacturer($q, $req))
            ->when(property_exists($req, 'SupportPartners') && count($req->SupportPartners), fn($q) => $q->whereIn('SupportPartnerName', $req->SupportPartners))
            ->when(property_exists($req, 'LocationNames') && count($req->LocationNames), fn($q) => $q->whereIn('LocationName', $req->LocationNames))
            ->when(property_exists($req, 'BrandNames') && count($req->BrandNames), fn($q) => $q->whereIn('vd.Brand', $req->BrandNames))
            ->when(property_exists($req, 'DepartmentNames') && count($req->DepartmentNames), fn($q) => $q->whereIn('vd.Department', $req->DepartmentNames))
            ->when(property_exists($req, 'StatusNames') && count($req->StatusNames), fn($q) => self::filterStatusNames($q, $req))
            ->when(property_exists($req, 'Year') && $req->Year, fn($q) => $q->whereYear('PurchaseDate', $req->Year))
            ->when(property_exists($req, 'Shared') && $req->Shared, fn($q) => $q->whereIn('vd.ItemTechId', $req->SharedItemTechId))
            ->when(property_exists($req, 'KeyFilters'), fn($q) => self::applyKeyFilters($q, $req))
            ->when(property_exists($req, 'TechAge') && $req->TechAge !== null, fn($q) => self::applyTechAgeFilter($q, $req->TechAge))
            ->when(property_exists($req, 'FiscalYearForecast') && $req->FiscalYearForecast !== null, fn($q) => self::applyFiscalYearForecastFilter($q, $req))
            ->when(property_exists($req, 'CurrentvsPreviousYear') && $req->CurrentvsPreviousYear !== null, fn($q) => self::applyCurrentVsPreviousYearFilter($q, $req))
            ->when(property_exists($req, 'FiveYearForecast') && $req->FiveYearForecast !== null, fn($q) => self::applyFiveYearForecastFilter($q, $req));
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
            self::applyAssetDetailsFilters($query, $keyFilters['AssetDetails'], $req);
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
                $query->whereNotNull('BudgetPaymentValue');
            } else {
                $query->whereNull('BudgetPaymentValue');
            }
        }

        if (property_exists($req, 'WithKeyFilters') && in_array('Finance', $req->WithKeyFilters)) {
            $query->whereNotNull($financeFilters);
        } else {
            $query->whereNull($financeFilters);
        }
    }

    private static function applyTechAgeFilter($q, $techAge)
    {
        $q->where('vd.Status', '<>', ItemTech::DISPOSEDNAME);

        $conditions = array_merge(
            self::purchaseDateConditions(),
            self::renewalDateConditions(),
            self::endOfLifeConditions()
        );

        if (isset($conditions[$techAge])) {
            $conditions[$techAge]($q);
        }

        return $q;
    }

    private static function purchaseDateConditions(): array
    {
        return [
            "Over5years" => fn($q) => $q->whereNotNull('PurchaseDt')
                ->whereRaw("PurchaseDt <= DATE_SUB(NOW(), INTERVAL 5 YEAR)"),

            "Between3and5years" => fn($q) => $q->whereNotNull('PurchaseDt')
                ->whereRaw("PurchaseDt <= DATE_SUB(NOW(), INTERVAL 3 YEAR)")
                ->whereRaw("PurchaseDt >= DATE_SUB(NOW(), INTERVAL 5 YEAR)"),

            "Lessthan3years" => fn($q) => $q->whereNotNull('PurchaseDt')
                ->whereRaw("PurchaseDt > DATE_SUB(NOW(), INTERVAL 3 YEAR)"),

            "UnknownAge" => fn($q) => $q->whereNull('PurchaseDt'),
        ];
    }

    private static function renewalDateConditions(): array
    {
        $col = 'tc.RenewalDate';

        return [
            "Over12months" => fn($q) => self::pastInterval($q, $col, 12),

            "9-12month" => fn($q) => self::betweenPastIntervals($q, $col, 9, 12),
            "6-9month" => fn($q) => self::betweenPastIntervals($q, $col, 6, 9),
            "3-6month" => fn($q) => self::betweenPastIntervals($q, $col, 3, 6),
            "1-3month" => fn($q) => self::betweenPastIntervals($q, $col, 1, 3),
            "0-1month" => fn($q) => self::betweenPastIntervals($q, $col, 0, 1),

            "30days" => fn($q) => self::futureInterval($q, $col, 30),
            "60days" => fn($q) => self::futureInterval($q, $col, 60),
            "90days" => fn($q) => self::futureInterval($q, $col, 90),
            "120days" => fn($q) => self::futureInterval($q, $col, 120),

            "UnknownDateRenewals" => fn($q) => $q->whereNull($col),
        ];
    }

    private static function endOfLifeConditions(): array
    {
        $col = 'EndOfLife';

        return [
            "90daysEOL" => fn($q) => self::futureInterval($q, $col, 90),
            "180daysEOL" => fn($q) => self::futureInterval($q, $col, 180),
            "270daysEOL" => fn($q) => self::futureInterval($q, $col, 270),
            "360daysEOL" => fn($q) => self::futureInterval($q, $col, 360),

            "UnknownDateEOL" => fn($q) => $q->whereNull($col),
        ];
    }

    private static function pastInterval($q, $column, $months)
    {
        return $q->whereNotNull($column)
            ->whereRaw("$column <= NOW()")
            ->whereRaw("$column < DATE_SUB(NOW(), INTERVAL $months MONTH)");
    }

    private static function betweenPastIntervals($q, $column, $from, $to)
    {
        return $q->whereNotNull($column)
            ->whereRaw("$column <= NOW()")
            ->whereRaw("$column >= DATE_SUB(NOW(), INTERVAL $to MONTH)")
            ->whereRaw("$column < DATE_SUB(NOW(), INTERVAL $from MONTH)");
    }

    private static function futureInterval($q, $column, $days)
    {
        return $q->whereNotNull($column)
            ->whereRaw("$column > NOW()")
            ->whereRaw("$column <= DATE_ADD(NOW(), INTERVAL $days DAY)");
    }

    private static function applyFiscalYearForecastFilter($q, $req)
    {
        $column = $req->FiscalYearForecast;

        $q->join('v_it_pack_ytd_fy as vit', 'vd.ItemTechId', '=', 'vit.ItemTechId');

        if ($column === 'Total') {
            return $q->whereRaw("
                ABS(COALESCE(SUBSTRING_INDEX(CAST(YTD AS CHAR), '.', -1) * vit.BudgetPaymentValue, 0)) +
                ABS(COALESCE(SUBSTRING_INDEX(CAST(Forecast AS CHAR), '.', -1) * vit.BudgetPaymentValue, 0)) > 0
            ")->whereNotNull('vit.BudgetPaymentValue');
        }

        return $q->whereRaw("
            ABS(COALESCE(SUBSTRING_INDEX(CAST($column AS CHAR), '.', -1) * vit.BudgetPaymentValue, 0)) > 0
        ")->whereNotNull('vit.BudgetPaymentValue');
    }

    private static function applyCurrentVsPreviousYearFilter($q, $req)
    {
        $column = $req->CurrentvsPreviousYear;

        return $q->join('v_it_spend_assets_fy as vits', 'vd.ItemTechId', '=', 'vits.ItemTechId')
                ->whereRaw("
                    ABS(COALESCE(SUBSTRING_INDEX(CAST($column AS CHAR), '.', -1) * vits.BudgetPaymentValue, 0)) > 0
                ");
    }

    private static function applyFiveYearForecastFilter($q, $req)
    {
        $column = $req->FiveYearForecast;

        $q->join('v_it_forecast_spend_4_years as vfs', 'vd.ItemTechId', '=', 'vfs.ItemTechId');

        if (property_exists($req, 'ExpenseType') && $req->ExpenseType) {
            $q->where('vfs.ExpenseType', $req->ExpenseType);
        }

        return $q->whereNotNull("vfs.$column");
    }

    private static function applyPartnerFilters($query, $partnerFilters, $req) {
        $query->where('vd.TechTypesId', '<>', ItemTech::FREEWARE);

        if (property_exists($req, 'WithKeyFilters') && in_array('Partner', $req->WithKeyFilters)) {
            $query->whereNotNull($partnerFilters);
        } else {
            $query->whereNull($partnerFilters);
        }
    }

    private static function applyAssetDetailsFilters($query, $assetDetailsFilters, $req) {
        $fin = array_filter($req->KeyFilters['AssetDetails'], fn($q) => $q != 'SerialNumber');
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

        if (
            property_exists($req, 'WithKeyFilters') &&
            in_array('AssetDetails', $req->WithKeyFilters)
        ) {
            $query->whereNotNull($fin)
                ->where('vd.TechTypesId', '<>', ItemTech::FREEWARE);
        } else {
            $query->whereNull($fin)
                ->where('vd.TechTypesId', '<>', ItemTech::FREEWARE);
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
        $searchField = ["ProductId^2", "ProductDescription", "ProductFeatures"];
        return [
            [
                "multi_match" => [
                    "query" => $searchInput,
                    "fields" => $searchField,
                    "type" => "phrase_prefix",
                    "operator" => "AND",
                    "boost" => 4
                ]
            ],
            [
                "multi_match" => [
                    "query" => $searchInput,
                    "fields" => $searchField,
                    "type" => "cross_fields",
                    "operator" => "AND",
                    "boost" => 4
                ]
            ],
            [
                "multi_match" => [
                    "query" => $searchInput,
                    "fields" => $searchField,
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

    public static function getItemTechIdsWithEmptyAttributeQuery($attributeName, $clientId)
    {
        $attributes = self::getTechGroupBasedAttributes($attributeName);
        $defaultAttributes = self::getDefaultLinkedAttributes($attributeName);
        $attributes = array_merge($attributes, $defaultAttributes);
        return ItemTech::select('ItemTech.ItemTechId')
        ->leftJoin(ITEMTECHATTRIBUTES_ALIAS, fn($q) =>
        $q->on('ita.ItemTechId', '=', 'ItemTech.ItemTechId')
            ->whereIn(
                'ita.AttributeId',
                array_map(
                    fn($el) => $el->TechAttributesId,
                    $attributes
                )
            ))
            ->whereIn(
                'ItemTech.TechTypesId',
                array_map(
                    fn($el) => $el->TechTypesId,
                    $attributes
                )
            )
            ->where(
                fn($q) => $q->whereNull('ita.TechAttributeValue')
                    ->orWhere('ita.TechAttributeValue', '')
            )
            ->where('ItemTech.ClientId', $clientId);
    }

    protected static function getDefaultLinkedAttributes($attributeName)
    {
        return DB::table('TechTypeTechAttributeLink as ttl')
            ->join(TECHATTRIBUTES_ALIAS, 'ta.TechAttributesId', '=', 'ttl.TechAttributeId')
            ->where('ta.AttributeName', $attributeName)
            ->selectRaw('ta.TechAttributesId, ttl.TechTypesId')
            ->get()
            ->toArray();
    }

    protected static function getTechGroupBasedAttributes($attributeName)
    {
        return DB::table('TechGroup_TechType_Link as ttl')
            ->join(
                'TechGroup_TypeTechAttributeLink as tt',
                'tt.TechGroupTypeId',
                '=',
                'ttl.TechGroup_TechType_LinkId'
            )
            ->join(TECHATTRIBUTES_ALIAS, 'ta.TechAttributesId', '=', 'tt.TechAttributeId')
            ->where('ta.AttributeName', $attributeName)
            ->select('ta.TechAttributesId', 'ttl.TechTypesId')
            ->get()
            ->toArray();
    }

    /**
     * get tech attributes
     */
    public static function getTechAttributes($clientId)
    {
        $defaultAttributes = [
            MACADDRESS => VARCHAR,
            SERIALNUMBER => VARCHAR,
            HOSTNAME => VARCHAR,
            IPADDRESS => VARCHAR
        ];

        $itemTechAttributes = DB::table('TechAttributes AS ta')
            ->join('ItemTechAttributes AS ita', 'ita.AttributeId', '=', 'ta.TechAttributesId')
            ->join('ItemTech AS it', function ($join) use ($clientId) {
                $join->on('ita.ItemTechId', '=', 'it.ItemTechId')
                    ->where('it.ClientId', $clientId);
            })
            ->where('TechAttributesStatus', ACTIVE)
            ->whereNotNull('TechAttributeValue')
            ->where('TechAttributeValue', '<>', '')
            ->whereNotIn('AttributeName', [MACADDRESS, SERIALNUMBER, HOSTNAME, STATIC_IP_ADDRESS])
            ->select('AttributeName', 'DataType')
            ->distinct()
            ->get()
            ->pluck('DataType', 'AttributeName')
            ->toArray();

        return array_merge($defaultAttributes, $itemTechAttributes);
    }

    /**
     * get tech attributes
     */
    public static function getCostTypeAttributes($clientId)
    {
        try {
            return DB::table('CostTypeAttribute AS cta')
                ->join('TechCostAttribute AS tca', 'cta.CostTypeAttributeId', '=', 'tca.CostTypeAttributeId')
                ->join('TechCost AS tc', 'tc.TechCostId', '=', 'tca.TechCostId')
                ->join('TechCostItemTechLink AS tcitl', 'tcitl.TechCostId', '=', 'tc.TechCostId')
                ->join('ItemTech AS it', function ($join) use ($clientId) {
                    $join->on('tcitl.ItemTechId', '=', 'it.ItemTechId')
                        ->where('it.ClientId', '=', $clientId);
                })
                ->whereNotNull('CostTypeAttributeValue')
                ->where('CostTypeAttributeValue', '<>', '')
                ->where('cta.Status', ACTIVE)
                ->where('tca.ClientId', $clientId)
                ->distinct()
                ->pluck('DataType', 'CostTypeAttributeName')
                ->toArray();
        } catch (\Exception $e) {
            Log::channel('asset-export-job')->error("Error while getting the technology cost type attributes",[
                'error' => $e->getMessage()
            ]);
        }
    }
}
