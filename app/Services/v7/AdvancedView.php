<?php

namespace App\Services\v7;

use App\Models\Contract\Contract;
use App\Models\Permission\ClientUserModulePermission;
use App\Models\Technology\ItemTech;
use App\Services\Traits\v7\TechnologyTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AdvancedView {
    use TechnologyTrait;

    /**
     * @var object
     */
    public static $query;

    /**
     * check if current user is partner
     * if partner then get his companyid
     * acc to companyid fetch contracts
     * get items list along with permissions from ContractItemTech
     */
    public static function getContractItems($req) {
        try {
            $user = auth('api')->user();
            $contractIds = Contract::where('CompanyIdTo', property_exists($req, 'Export') &&
                        $req->Export ?
                        $req->CompanyId :
                        $user->userClientLink->CompanyId
                    )
                ->join('ContractType as ct', 'ct.ContractTypeId', '=', 'Contract.ContractTypeId')
                ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                ->where('ct.ClientRoleIdTo', property_exists($req, 'Export') &&
                        $req->Export ?
                        $req->RoleId :
                        $user->userClientLink->userClient->RoleId
                        )
                ->pluck('ContractPermissionId', 'ContractId')->toArray();

            $contractItems = DB::table('ContractItemTech')
                            ->whereIn('ContractItemTechStatus', [1, 2, 4])
                            ->whereIn('ContractId', array_keys($contractIds))
                            ->get();

            $items = array();
            // get each contract with permission
            foreach ($contractIds as $contractId => $permissionId) {
                //get list of itemtechid from contract
                $itemTechId = $contractItems->where('ContractId', '=', $contractId)
                            ->pluck('ContractItemTechStatus', 'ItemTechId');
                //return multiple values as one contract can have multiple tech
                // associate permission with each itemtech
                foreach ($itemTechId as $techId => $status) {
                    $obj = new \stdClass;
                    $obj->Status = $status;
                    // check if there is already tech exists with permission read, then overwrite it
                    if ((array_key_exists($techId, $items) &&
                        $items[$techId]->Permission == 1) ||
                        !array_key_exists($techId, $items)
                        ) {
                        $obj->Permission = $permissionId;
                    } else {
                        $obj->Permission = 1;
                    }
                    $items[$techId] = $obj;
                }
            }
            return self::getAddedTechListing($req, $items);
        } catch (Exception $e) {
            Log::info($e->getMessage());
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

     /**
     * display all tech added by logged in client
     */
    private static function getAddedTechListing($req, $itemIds) {
        try {
            self::$query  = DB::table(DB::raw(self::getItemTechRawQuery())
                )->select(
                    'vd.ClientId',
                    'vd.ItemTechId',
                    'vd.Item',
                    'vd.GroupName',
                    'vd.Brand',
                    'vd.ProductDescription',
                    'vd.EndOfLife',
                    'vd.RenewalDate',
                    'vd.Department',
                    'vd.Status',
                    'vd.TechTypesId',
                    'vd.TechType',
                    DB::raw(
                            "CASE WHEN vd.ItemTechStatus = 'Deleted'
                            THEN 'Removed'
                            ELSE vd.ItemTechStatus
                            END as ItemTechStatus"
                        ),
                    DB::raw('LocationName as LocationId'),
                    'LocationName',
                    DB::raw('AssignID as AssignId'),
                    'vd.ProductId',
                    'vd.AssetId',
                    'vd.CreatedAt',
                    'vd.BrandId',
                    'vd.Agent',
                    'vd.WarrantyEndDt',
                    'vd.PurchaseDt'
                )->groupByRaw('1,2,3,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,23');

            if (isset($req->sortModel) && count($req->sortModel)) {
                // Loop through the sort model and apply sorting
                foreach ($req->sortModel as $sort) {
                    self::$query->orderBy($sort['colId'], $sort['sort']);
                }
            } else {
                self::$query->orderBy('Brand', 'asc');
            }

            $perPageCount = !property_exists($req, 'PerPage') ? ItemTech::PAGE_COUNT_10 : $req->PerPage;
            self::$query = self::addfilter($req, $itemIds);

            // Apply sorting
            self::applySorting($req);

            if (isset($req->filterModel) && count($req->filterModel)) {
                self::addTextFilter($req);
            }

            return (property_exists($req, 'Export') && $req->Export)
            ? self::$query->get()
            : self::$query->paginate($perPageCount);
        } catch (Exception $e) {
             throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @SuppressWarnings("php:S134","php:S1067")
     */
    private static function addTextFilter($request) { //NOSONAR
        try {
            // Process each filter
            foreach ($request->filterModel as $column => $filter) {
                if (
                    (
                        $filter['filterType'] === 'text'
                        && !isset($filter['type'])
                        && !array_key_exists('filter', $filter)
                    )
                    || (
                        $filter['filterType'] === 'date'
                        && !array_key_exists('dateFrom', $filter)
                    )
                ) {
                    self::$query->where(function ($q) use ($filter, $column) {
                        $first = true;
                        $index = 0;
                        $conditions = $filter["conditions"];
                        while (isset($conditions[$index])) {
                            $condition = $conditions[$index];
                            if ($first) {
                                self::applyTextFilter($q, $condition, $column);
                                $first = false;
                            } else {
                                $operator = isset($filter['operator']) ? $filter['operator'] : 'AND';
                                self::applyTextFilter($q, $condition, $column, $operator);
                            }
                            $index++;
                        }
                    });
                } elseif (
                    (
                        $filter['filterType'] === 'text'
                        && (
                            isset($filter['type'])
                            || array_key_exists('filter', $filter)
                        )
                    )
                    || (
                        $filter['filterType'] === 'date'
                        && array_key_exists('dateFrom', $filter)
                    )
                ) {
                    self::$query->where(function ($q) use ($filter, $column) {
                        self::applyTextFilter($q, $filter, $column);
                    });
                } else {
                    self::$query;
                }
            }
            return self::$query;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function applyTextFilter($query, $condition, $column, $operator = 'AND') {
        try {
                switch ($condition['type']) {
                    case 'contains':
                        $query->where($column, 'LIKE', '%' . $condition['filter'] . '%', $operator);
                        break;
                    case 'notContains':
                        $query->where($column, 'NOT LIKE', '%' . $condition['filter'] . '%', $operator);
                        break;
                    case 'equals':
                        if($condition['filterType'] === 'text') {
                            $query->where($column, '=', $condition['filter'], $operator);
                        } else {
                            $dateFrom = Carbon::parse($condition['dateFrom'])->startOfDay()->format(Y_M_D_H_I_S);
                            $query->whereDate($column, '=', $dateFrom, $operator);
                        }
                        break;
                    case 'notEquals':
                        $query->where($column, '!=', $condition['filter'], $operator);
                        break;
                    case 'startsWith':
                        $query->where($column, 'LIKE', $condition['filter'] . '%', $operator);
                        break;
                    case 'endsWith':
                        $query->where($column, 'LIKE', '%' . $condition['filter'], $operator);
                        break;
                    case 'blank':
                        $query->whereNull($column, $operator);
                        break;
                    case 'notBlank':
                        $query->whereNotNull($column, $operator);
                        break;
                    case 'inRange':
                        // Parse the dates from the condition
                        $dateFrom = Carbon::parse($condition['dateFrom'])->startOfDay()->format(Y_M_D_H_I_S);
                        $dateTo = isset($condition['dateTo'])
                        ? Carbon::parse($condition['dateTo'])->endOfDay()->format(Y_M_D_H_I_S)
                        : null;
                        $query->whereBetween($column, [$dateFrom, $dateTo], $operator);
                        break;
                    case 'lessThan':
                        $dateFrom = Carbon::parse($condition['dateFrom'])->format(Y_M_D_H_I_S);
                        $query->whereDate($column, '<', $dateFrom, $operator);
                        break;
                    case 'greaterThan':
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

    // Extracted method for sorting logic
    private static function applySorting($req) {
        if (isset($req->sortModel) && count($req->sortModel)) {
            foreach ($req->sortModel as $sort) {
                self::$query->orderBy($sort['colId'], $sort['sort']);
            }
        } else {
            self::$query->orderBy('Brand', 'asc');
        }
    }

    private static function addfilter($req, $itemIds) {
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

            return self::$query
                ->when($req->ItemTechStatus, fn($q) => $q->whereNotIn('vd.ItemTechStatus', $req->ItemTechStatus))
                ->when(count($itemIds) > 0, fn($q) => $q->whereIn('vd.ItemTechId', array_keys((array)$itemIds)))
                ->when(count($itemIds) === 0, fn($q) => self::applyClientPermissions($q, $clientId, $permission))
                ->when(property_exists($req, 'ItemTechId'), fn($q) => $q->where('vd.ItemTechId', $req->ItemTechId))
                ->when($searchItemAssignedId != '', fn($q) => $q->where('ItemAssignedId', $searchItemAssignedId))
                ->when(isset($req->fetchOnlyDiscoverdAssets), fn($q) => self::filterDiscoveredAssets($q, $req))
                ->when($req->GroupName, fn($q) => self::filterGroupName($q, $req))
                ->when(property_exists($req, 'UserId'), fn($q) => self::filterByUserRole($q, $req))
                ->when(property_exists($req, 'ParentOrChildId'), fn($q) => self::filterParentChild($q, $req))
                ->when(property_exists($req, 'TechTypes') &&
                        count($req->TechTypes), fn($q) => $q->whereIn('vd.TechType', $req->TechTypes))
                ->when(property_exists($req, 'Suppliers') &&
                        count($req->Suppliers), fn($q) => $q->whereIn('vd.SupplierName', $req->Suppliers))
                ->when($req->Manufacturer && count($req->Manufacturer), fn($q) => self::filterManufacturer($q, $req))
                ->when(property_exists($req, 'SupportPartners') &&
                    count($req->SupportPartners), fn($q) => $q->whereIn('SupportPartnerName', $req->SupportPartners))
                ->when(property_exists($req, 'LocationNames') &&
                    count($req->LocationNames), fn($q) => $q->whereIn('LocationName', $req->LocationNames))
                ->when(property_exists($req, 'BrandNames') &&
                    count($req->BrandNames), fn($q) => $q->whereIn('vd.Brand', $req->BrandNames))
                ->when(property_exists($req, 'DepartmentNames') &&
                    count($req->DepartmentNames), fn($q) => $q->whereIn('vd.Department', $req->DepartmentNames))
                ->when(property_exists($req, 'StatusNames') &&
                    count($req->StatusNames), fn($q) => self::filterStatusNames($q, $req))
                ->when(property_exists($req, 'Year') && $req->Year, fn($q) => $q->whereYear('PurchaseDate', $req->Year))
                ->when(property_exists($req, 'Shared') && $req->Shared, fn($q) => $q->whereIn('vd.ItemTechId', $req->SharedItemTechId))
                ->when(property_exists($req, 'KeyFilters'), fn($q) => self::applyKeyFilters($q, $req));
        } catch (\Exception $e) {
            throw new \Exception($e); //NOSONAR
        }
    }
}
