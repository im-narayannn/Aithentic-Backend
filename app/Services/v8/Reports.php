<?php

namespace App\Services\v8;

use App\Events\v8\ExportFiles;
use App\Models\Address\AddressBook;
use App\Models\Company\CompanyAddress;
use App\Models\Contract\Contract;
use App\Models\Partner\Partner;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use App\Models\Alerts\Alert;
use App\Models\Clients\Client;
use App\Models\Clients\ClientRole;
use App\Models\Contract\ContractDraft;
use App\Models\Department;
use App\Models\User\UserGridState;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class Reports
{
    /**
     * response array
     */
    protected $response = [];

    /**
     * loggedin user
     */
    protected $user;

    /**
     * loggedin userclientlink
     */
    protected $userClientLink;

    protected $ocsDbName;
    protected $apiDbName;

    public function __construct()
    {
        $this->ocsDbName = config('database.connections.mysql_ocs.database');
        $this->apiDbName = config('database.connections.mysql.database');
    }

    /**
     * @return mixed
     */
    public function getAction($request, $action)
    {
        switch ($action) {
            case "getKeyData":
                $this->response = $this->getKeyData($request);
                break;
            case "getModulesData":
                $this->response = $this->getModulesData($request);
                break;
            case "techTypesData":
                $this->response = $this->getTechTypesData($request);
                break;
            case "getAlertsData":
                $this->response = $this->getAlertsData($request);
                break;
            default:
                $this->response = null;
        }
        return $this->response;
    }

    public static function getAlertFilters($request) {
        try {
            $perPage = 10; // Number of records per page
            $page = $request->page ?? 1; // Get page number, default to 1
            $offset = ($page - 1) * $perPage; // Calculate offset
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            $clientId = $userClientLink->ClientId;
            $searchInput = $request->searchInput;

            $teamMembers = UserClientLink::where('ClientId', $clientId)
                ->join('User as u', 'u.UserId', '=', 'UserClientLink.UserId')
                ->where('u.UserStatus', '<>', User::DELETED)
                ->where('u.UserStatus', ACTIVE)
                ->distinct()
                ->selectRaw('u.UserId, concat(u.FirstName, " ", u.LastName) as UserName')
                ->orderBy('u.UserId', 'ASC')
                ->pluck('UserName')->toArray();

            $assetIds = DB::table('ItemTech')
                ->where('ClientId', $userClientLink->ClientId)
                ->when($searchInput, function ($q) use ($searchInput) {
                    $q->where('AssetId', 'LIKE', '%' . $searchInput . '%');
                })
                ->orderBy('ItemTechId', 'desc')
                ->offset($offset)
                ->limit($perPage)
                ->pluck('AssetId')
                ->toArray();
            if ($request->OnlyAssetId) {
                return [
                    'assetIds' => $assetIds
                ];
            } else {
                return [
                    'teamMembers' => $teamMembers,
                    'assetIds' => $assetIds
                ];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getKeyData()
    {
        try {
            $this->user = auth('api')->user();
            $this->userClientLink = $this->user->userClientLink;
            $clientId = $this->userClientLink->ClientId;
            $departmentCount = Department::where('cd.ClientId', $clientId)
            ->leftjoin('ClientDeptLink as cd', function ($join) use ($clientId) {
                $join->on('Department.DepartmentId', '=', 'cd.DepartmentId')
                    ->where('cd.ClientId', '=', $clientId);
            })
             ->selectRaw('
                            MIN(Department.DepartmentId) as DepartmentId
                        ')
            ->where(function ($q) {
                        $q->whereNull('cd.DeletedAt')
                            ->whereNull('Department.DeletedAt');
            })->count();

            $locations = CompanyAddress::join(
                                                'AddressBook as ab',
                                                'CompanyAddress.AddressBookId',
                                                '=',
                                                'ab.AddressBookId'
                                            )
                ->join('Client as c', 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->where([
                        'CompanyId' => $this->userClientLink->CompanyId,
                        'AddressTypeId' => AddressBook::OFFICE_ADR,
                        'c.RoleId' => $this->userClientLink->userClient->RoleId,
                        'CompanyAddress.ClientIdAddedBy' => $this->userClientLink->ClientId
                    ])
                ->where('LocationTypeStatus', '<>', CompanyAddress::DELETED)
                ->selectRaw('count(lt.LocationTypeId) as LocationCount')->first();

            $userIds = UserClientLink::with('userClient')
                    ->where("CompanyId", $this->userClientLink->CompanyId)
                    ->whereHas('userClient', fn ($q) => $q->where('RoleId', $this->userClientLink->userClient->RoleId))
                    ->distinct()
                    ->pluck('UserId')->toArray();

            $teamMembers = DB::table('User')->where('UserStatus', '<>', User::DELETED)
                ->join('UserRoleLink as url', 'url.UserId', '=', 'User.UserId')
                ->join('UserRole as ur', 'ur.UserRoleId', '=', 'url.RoleId')
                ->join('ClientDeptLink as cdl', 'cdl.ClientDeptLinkId', '=', 'User.ClientDeptLinkId')
                ->join('Department as d', 'd.DepartmentId', '=', 'cdl.DepartmentId')
                ->whereIn('User.UserId', $userIds)
                ->selectRaw('count(User.UserId) as UserCount')->first();

            $assignees = ItemAssigned::where('ClientId', $this->userClientLink->ClientId)
                ->whereNull('UserId')->where('ItemAssignedStatus', '<>', ItemAssigned::DELETED)
                ->selectRaw('count(ItemAssigned.ItemAssignedId) as AssigneeCount')->first();

            $partners = Partner::where('ClientId', $this->userClientLink->ClientId)
                ->where('Status', '<>', Partner::DELETED)
                ->selectRaw('count(PartnerId) as PartnerCount')->first();

            $companyId = $this->userClientLink->CompanyId;

            $contracts = Contract::selectRaw('ContractId')
                            ->distinct()
                            ->where(function ($q) use ($companyId) {
                                $q->where('CompanyIdFrom', $companyId)
                                ->orWhere('CompanyIdTo', $companyId);
                            });

            $contractCount = ContractDraft::selectRaw('ContractDraftId as ContractId')
                ->distinct()->where('ClientIdFrom', $this->userClientLink->ClientId)
                ->where('ContractDraftStatus', '<>', Contract::DELETED)
                ->unionAll($contracts)->count();

            return [
                'Departments' => $departmentCount,
                'Locations' => $locations->LocationCount,
                'TeamMembers' => $teamMembers->UserCount,
                'Assignees' => $assignees->AssigneeCount,
                'Partners' => $partners->PartnerCount,
                'Contracts' => $contractCount
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getTechTypesData()
    {
        try {
            $this->user = auth('api')->user();
            $this->userClientLink = $this->user->userClientLink;
            $techTypesData = DB::table('TechTypes')
                            ->leftJoin('ItemTech as it', function ($join) {
                                $join->on('it.TechTypesId', '=', 'TechTypes.TechTypesId')
                                    ->where('it.ClientId', $this->userClientLink->ClientId)
                                    ->where('ItemTechStatus', ItemTech::ACTIVE);
                            })
                            ->selectRaw('TechTypes.TechTypesId,
                                TechTypes.TechType,
                                COALESCE(COUNT(it.ItemTechId), 0) as TechnologyCount'
                            )
                            ->groupBy('TechTypes.TechTypesId', 'TechTypes.TechType')
                            ->orderBy('TechTypes.TechTypesId', 'asc')
                            ->get();


            $techTypesDataCount = [];

            foreach ($techTypesData as $value) {
                $techTypesDataCount[$value->TechType] = $value->TechnologyCount;
            }
            return $techTypesDataCount;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getAlertsData($request) {
        try {
            $user = auth('api')->user();
            $userId = $user ? $user->UserId : $request->UserId;
            $sort = getSorting($request->Sort, 'CreatedAt', 'desc');
            $dateLowerLimit = now()->subHours(24);
            if($request->TimerUnit == 'Days') {
                $dateLowerLimit = now()->subDays($request->TimerValue);
            } elseif($request->TimerUnit == 'Hours') {
                $dateLowerLimit = now()->subHours($request->TimerValue);
            } elseif($request->TimerUnit == 'Months') {
                $dateLowerLimit = now()->subMonths($request->TimerValue);
            }
            $dateUpperLimit = now();
            $query = Alert::with('source')
            ->join('ItemTechLog as itl', function ($join) {
                $join->on('itl.ItemTechId', '=', 'Alert.EntityId')
                    ->whereBetween(DB::raw('DATE_FORMAT(Alert.CreatedAt, "%Y-%m-%d %H:%i")'), [
                        DB::raw('DATE_FORMAT(itl.LogCreatedAt, "%Y-%m-%d %H:%i")'),
                        DB::raw('DATE_FORMAT(DATE_ADD(itl.LogCreatedAt, INTERVAL 2 MINUTE), "%Y-%m-%d %H:%i")')
                    ]);
            })
            ->join('ItemTech as it', 'it.ItemTechId', '=', 'itl.ItemTechId')
            ->join('User as u', 'u.UserId', '=', 'itl.UpdatedBy')
            ->whereBetween('Alert.CreatedAt', [$dateLowerLimit, $dateUpperLimit])
            ->selectRaw(
                        'AlertId,
                        AlertType,
                        Alert.UserId,
                        EntityId as EI,
                        AlertSourceTypeId,
                        Content, IsRead,
                        Alert.CreatedAt,
                        concat(u.FirstName, " ", u.LastName) as UserName'
                    )
            ->where(['Alert.UserId' => $userId])
            ->where('Alert.Status', '<>', ItemTech::DELETED)
            ->when($request->AssetId, function ($q) use ($request) {
                $q->where('it.AssetId', $request->AssetId);
            })
            ->when($request->ActionedBy, function ($q) use ($request) {
                $q->whereRaw('concat(FirstName, " ", LastName) = ?', ["{$request->ActionedBy}"]);
            })
            ->groupByRaw('1,2,3,4,5,6,7,8,9')
            ->orderByRaw($sort['Column'] . ' ' . $sort['Value']);
            if($request->Export) {
                return $query->get();
            } else {
                return $query->paginate(!$request->PerPage ? ItemTech::PAGE_COUNT_10 : $request->PerPage);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * export alerts data
     */
    public static function exportAlertsData($request)
    {
        try {
            return broadcast(new ExportFiles(ALERTS_EXPORT, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getModulesData() {
        try {
            $this->user = auth('api')->user();
            $this->userClientLink = $this->user->userClientLink;
            $subscription = $this->userClientLink->subscription;

            // optimization on query
            if ($this->userClientLink->userClient->RoleId != ClientRole::ENDUSER) {
                $contractIds = Contract::whereIn('ContractStatusId',
                    [
                        Contract::ACCEPTED, Contract::REACTIVATED, Contract::ACTIVE
                    ])
                    ->where('ClientIdFrom', $this->userClientLink->ClientId)
                    ->orWhere('ClientIdTo', $this->userClientLink->ClientId)
                    ->distinct()
                    ->pluck('ContractId')->toArray();

                $itemIds = DB::table('ContractItemTech')
                    ->where('ContractItemTechStatus', 1)
                    ->whereIn('ContractId', array_keys($contractIds))
                    ->pluck('ItemTechId');

                $totalCreatedAssets = DB::table('v_ItemTech')->whereIn('ItemTechId', $itemIds)
                    ->join('ItemTechHierarchy as ith', 'ith.ItemTechChildId', '=', 'v_ItemTech.ItemTechId')
                    ->whereNull('ith.ItemTechParentId')
                    ->where('v_ItemTech.ItemTechStatus', ACTIVE)
                    ->count();

            } else {
                $totalCreatedAssets = DB::table('v_ItemTech')->where('ClientId', $this->userClientLink->ClientId)
                    ->where('ItemTechStatus', ACTIVE)
                    ->count();
            }

            $networkDiscoveryCount = DB::table($this->ocsDbName.'.accountinfo as ai')
                ->join($this->ocsDbName.'.tag_client_link as tcl', 'tcl.TAG', '=', 'ai.TAG')
                ->where('tcl.CLIENTID', $this->userClientLink->ClientId)
                ->distinct('tcl.tag')
                ->count('tcl.tag');

            $subscriptionConnectorsCount = DB::connection('mysql_sip')
                ->table(config('database.connections.mysql.database').'.Client as c')
                ->leftJoin(
                    DB::raw('(
                        SELECT DISTINCT
                            a1.IntegrationClientId AS IntegrationClientId,
                            a7.ProductId AS ProductId,
                            b1.BrandName AS BrandName,
                            b1.BrandId AS BrandId,
                            CASE WHEN a1.ProductTenantId = "" THEN NULL ELSE a1.CreatedAt END AS CreatedAt,
                            a2.EndTime AS LastRun,
                            a1.ProductTenantId AS ProductTenantId,
                            a2.Status AS RunStatus,
                            a2.StartTime AS StartTime,
                            CASE WHEN a1.ProductTenantId = "" THEN NULL ELSE a1.Status END AS ConnectionStatus,
                            a1.CreatedBy AS CreatedBy,
                            a1.ScheduleName AS ScheduleName,
                            a1.OnDemandSchedule AS OnDemandScheduleName,
                            a4.SchedulerGroup AS SchedulerGroup,
                            NULL AS Schedule,
                            NULL AS NextRunDate,
                            NULL AS TokenExpiry,
                            a1.ClientId AS ClientId,
                            a6.ClientStatus AS ClientStatus,
                            a5.ItemTechId AS ItemTechId,
                            a4.BrandProductId AS BrandProductId
                        FROM
                            SipIntegrationClient a1
                        LEFT JOIN (
                            SELECT tmp1.WorkerId, tmp1.ClientId, tmp1.BrandProductId, StartTime, EndTime, Status
                            FROM SipWorker tmp
                            JOIN (
                                SELECT MAX(WorkerId) AS WorkerId, ClientId, BrandProductId
                                FROM SipWorker
                                WHERE ClientId = '.$this->userClientLink->ClientId.'
                                GROUP BY ClientId, BrandProductId
                            ) tmp1 ON tmp.WorkerId = tmp1.WorkerId
                        ) a2 ON a1.ClientId = a2.ClientId AND a1.BrandProductId = a2.BrandProductId
                        LEFT JOIN (
                            SELECT * FROM '.config("database.connections.mysql.database").'.UserClientLink WHERE ClientId = '.$this->userClientLink->ClientId.'
                        ) a3 ON a3.ClientId = a1.ClientId
                        LEFT JOIN (
                            SELECT * FROM '.config("database.connections.mysql.database").'.Client WHERE ClientId = '.$this->userClientLink->ClientId.'
                        ) a6 ON a6.ClientId = a3.ClientId
                        LEFT JOIN SipIntegrationProduct a4 ON a4.BrandProductId = a1.BrandProductId
                        LEFT JOIN (
                            SELECT tmp.* FROM '.config("database.connections.mysql.database").'.ItemTech tmp
                            JOIN (
                                SELECT MIN(ItemTechId) AS ItemTechId, ClientId, BrandProductId
                                FROM '.config("database.connections.mysql.database").'.ItemTech
                                WHERE ItemTechStatus <> "Deleted" AND BrandProductId IN (SELECT BrandProductId FROM SipIntegrationProduct) AND ClientId = '.$this->userClientLink->ClientId.'
                                GROUP BY ClientId, BrandProductId
                            ) tmp1 ON tmp.ItemTechId = tmp1.ItemTechId
                        ) a5 ON a5.ClientId = a3.ClientId AND a5.ItemTechStatus <> "Deleted" AND a5.BrandProductId = a1.BrandProductId
                        LEFT JOIN '.config("database.connections.mysql.database").'.BrandProductMaster a7 ON a7.BrandProductId = a1.BrandProductId
                        LEFT JOIN '.config("database.connections.mysql.database").'.Brand b1 ON b1.BrandId = a7.BrandId
                        WHERE a1.ClientId = '.$this->userClientLink->ClientId.'
                    ) as sct'),
                    'sct.ClientId', '=', 'c.ClientId'
                )
                ->where('c.ClientStatus', '=', Client::ACTIVE)
                ->where('sct.ClientId', '=', $this->userClientLink->ClientId)
                ->select(
                    DB::raw('COUNT(sct.ProductId) as TotalCount'),
                    DB::raw('SUM(
                        CASE
                            WHEN (sct.ProductTenantId IS NOT NULL OR sct.ProductTenantId != "") 
                            AND (sct.ConnectionStatus IS NOT NULL OR sct.ConnectionStatus = "Active")
                            THEN 1
                            ELSE 0
                        END
                    ) as ConnectionCount')
                )
                ->first();
            return [
                'Technology' => [
                    'TechnologyCount' => $totalCreatedAssets,
                    'MaxAssets' => $subscription ? $subscription->MaxAssets : 0,
                ],
                'NetworkDiscovery' => [
                    'NetworkDiscoveryCount' => $networkDiscoveryCount,
                    'MaxCount' => 50,
                ],
                'SubscriptionConnectors' => [
                    'SubscriptionConnectorsCount' => $subscriptionConnectorsCount->ConnectionCount,
                    'MaxCount' =>$subscriptionConnectorsCount->TotalCount,
                ],
                'CloudSecurity' => [
                    'CloudSecurityCount' => 0,
                    'MaxCount' => 0,
                ],
                'HelpDesk' => [
                    'HelpDeskCount' => 0,
                    'MaxCount' => 0,
                ]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public static function getItemTechLogs($request) {
        try {
            $user = auth('api')->user() ?? User::find($request->UserId);
            $userClient = $user->userClientLink;
            $query = DB::connection()->query()->fromSub(function ($query) use($userClient) {
                $query->from('ItemTechLog as itl')
                ->join('v_ItemTech as vit', 'vit.ItemTechId', '=', 'itl.ItemTechId')
                ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'vit.AddressBookId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->join('TechCostItemTechLink as titl', 'titl.ItemTechId', '=', 'itl.ItemTechId')
                ->join('TechCost', 'TechCost.TechCostId', '=', 'titl.TechCostId')
                ->join('BrandProductMaster as bpm', 'bpm.BrandProductId', '=', 'vit.BrandProductId')
                ->join('User as u', 'u.UserId', '=', 'itl.UpdatedBy')
                ->where('vit.ClientId', $userClient->ClientId)
                ->where('vit.ItemTechStatus', ItemTech::ACTIVE)
                ->selectRaw('
                    vit.ItemTechId,
                    vit.ClientId,
                    vit.AssetId,
                    bpm.ProductId as ProductName,
                    itl.AreaChanged,
                    itl.UpdatedAt,
                    concat(u.FirstName, " ", u.LastName) as UpdatedBy,
                    bpm.ProductDescription,
                    itl.OldValue,
                    itl.NewValue,
                    itl.Comment,
                    vit.LifeCycleStatusName as LifeCycleStatus,
                    vit.AssignedName as AssignedTo,
                    vit.DepartmentName as Department,
                    vit.GroupName as "Group",
                    vit.BrandName as Brand,
                    lt.LocationTypeName as Location,
                    vit.TechType as TechnologyType,
                    TechCost.RenewalDate as RenewalDate,
                    (select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as HostName,
                    (select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as SerialNumber,
                    (select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as MacAddress,
                    (select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as VersionNumber,
                    (select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as VerifiedDate
                ', ['Computer/Host Name','Serial Number' , 'Mac Address', 'Product Version', 'Verified Date']);
                }, 'it');
            if (isset($request->filterModel) && count($request->filterModel)) {
                $query = self::addTextFilter($request, $query);
            }

            if (isset($request->sortModel) && count($request->sortModel)) {
                // Loop through the sort model and apply sorting
                foreach ($request->sortModel as $sort) {
                    $query->orderBy($sort['colId'], $sort['sort']);
                }
            }

            if($request->Export) {
                return $query->get();
            } else {
                return $query->paginate(!$request->PerPage ? ItemTech::PAGE_COUNT_10 : $request->PerPage);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * export alerts data
     */
    public static function exportItemTechLogs($request) {
        try {
            return broadcast(new ExportFiles(ASSET_LOGS, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public static function getUserGridState($request)
	{
		try {
            $user = auth('api')->user();
            $userId = $user->UserId;
            $moduleName = $request->ModuleName ?? UserGridState::ASSET_UPDATES;
            $data = DB::table('UserGridState')->where('UserId', $userId)
                        ->where('GridModule', $moduleName)
                        ->where('Status', ACTIVE)->value('State');
            return json_decode($data, true);
		} catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
	}

    public static function saveUserGridState($request)
	{
		try {
            $user = auth('api')->user();
            $userId = $user->UserId;
            $userClient = $user->userClientLink;
            $state = $request->GridData;
            $moduleName = $request->ModuleName ?? UserGridState::ASSET_UPDATES;
            $previousGridVersion = UserGridState::where('UserId', $userId)
                ->where('GridModule', $moduleName)
                ->orderByRaw('CAST(UserGridVersion AS DECIMAL(10,2)) DESC')
                ->value('UserGridVersion');
            if ($request->has('Default') && $request->Default) {
                UserGridState::where('UserId', $userId)->where('GridModule', $moduleName)
                    ->where('Status', ACTIVE)->update(['Status' => UserGridState::INACTIVE]);
                UserGridState::where('UserId', $userId)->where('GridModule', $moduleName)
                    ->where('UserGridVersion', '1.0')->update(['Status' => UserGridState::ACTIVE]);
            } else {
                if ($previousGridVersion !== null) {
                    // Convert the version to a float, add 1, and format it back to a string
                    UserGridState::where('UserId', $userId)->where('GridModule', $moduleName)
                            ->where('Status', ACTIVE)->update(['Status' => UserGridState::INACTIVE]);
                    $newGridVersion = number_format((float)$previousGridVersion + 1, 1, '.', '');
                } else {
                    // If there is no existing version, start with 1.0
                    $newGridVersion = '1.0';
                }

                // Create dynamic grid name based on the module
                $moduleFormatted = str_replace(' ', '', ucwords(str_replace('_', ' ', $moduleName))); // Format module name
                $userGridName = sprintf('%sGrid_User%d_Version%s', $moduleFormatted, $userId, $newGridVersion);
                $data = [
                    'UserId' => $userId,
                    'ClientId' => $userClient->ClientId,
                    'GridModule' => $moduleName,
                    'GridModuleVersion' => 1,
                    'UserGridName' => $userGridName,
                    "UserGridVersion" => $newGridVersion,
                    "State" => $state,
                    "Status" => UserGridState::ACTIVE
                ];
                UserGridState::create($data);
            }
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
	}
    /**
     * @SuppressWarnings("php:S134","php:S1067")
     */
    private static function addTextFilter($request, $query) { //NOSONAR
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
                    $query->where(function ($q) use ($filter, $column) {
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
                    $query->where(function ($q) use ($filter, $column) {
                        self::applyTextFilter($q, $filter, $column);
                    });
                } else {
                    $query;
                }
            }
            return $query;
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
}
