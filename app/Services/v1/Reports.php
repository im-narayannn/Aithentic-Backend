<?php

namespace App\Services\v1;

use App\Events\v1\ExportFiles;
use App\Models\Address\AddressBook;
use App\Models\Clients\ClientDeptLink;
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

    public static function getAlertFilters() {
        try {
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            $clientId = $userClientLink->ClientId;

            $teamMembers = UserClientLink::where('ClientId', $clientId)
                ->join('User as u', 'u.UserId', '=', 'UserClientLink.UserId')
                ->where('u.UserStatus', '<>', User::DELETED)
                ->where('u.UserStatus', ACTIVE)
                ->distinct()
                ->selectRaw('u.UserId, concat(u.FirstName, " ", u.LastName) as UserName')
                ->orderBy('u.UserId', 'ASC')
                ->pluck('UserName')->toArray();

            $assetIds = DB::table('v_ItemTech')->where('ClientId', $userClientLink->ClientId)
                                ->orderBy('ItemTechId', 'desc')
                                ->pluck('AssetId')->toArray();

            return [
                'teamMembers' => $teamMembers,
                'assetIds' => $assetIds
            ];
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
                        DB::raw('DATE_FORMAT(itl.UpdatedAt, "%Y-%m-%d %H:%i")'),
                        DB::raw('DATE_FORMAT(DATE_ADD(itl.UpdatedAt, INTERVAL 1 MINUTE), "%Y-%m-%d %H:%i")')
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

            $networkDiscoveryAgents = DB::table($this->ocsDbName.'.accountinfo as ai')
                ->join($this->ocsDbName.'.tag_client_link as tcl', 'tcl.TAG', 'ai.TAG')
                ->join($this->ocsDbName
                    .'.bios as b', 'b.HARDWARE_ID', 'ai.HARDWARE_ID')
                ->join($this->ocsDbName.'.hardware as h', 'h.ID', 'ai.HARDWARE_ID')
                ->join($this->ocsDbName.'.networks as n', function($q) {
                    $q->on('n.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
                        ->on('n.IPADDRESS', '=', DB::raw('trim(SUBSTRING_INDEX(`h`.`IPADDR`, "/", 1))'));
                })
                ->leftJoin($this->ocsDbName
                    .'.netmap as nm', 'nm.HARDWARE_ID', 'ai.HARDWARE_ID')
                ->leftJoin($this->ocsDbName
                    .'.matched_assets as ma', 'ma.ENTITYID', 'n.MACADDR')
                ->leftJoin(config('database.connections.mysql.database')
                    .'.ItemTech as it', 'it.ItemTechId', 'ma.ITEMTECHID')
                ->selectRaw("n.MACADDR as Id,
                    ai.HARDWARE_ID as HardwareId,
                    ai.TAG as Tag,
                    h.USERID as ConnectedUser,
                    h.NAME as HostName,
                    h.WORKGROUP as WorkGroup,
                    h.OSNAME as OSName,
                    n.IPADDRESS as IPAddress,
                    n.MACADDR as MacAddress,
                    count(distinct nm.MAC) as IPDiscoveredAssets,
                    it.AssetId as AssetId,
                    b.SMODEL AS Model,
                    (select cpus.TYPE from ".$this->ocsDbName
                        .".cpus where (cpus.HARDWARE_ID = h.ID) limit 1) AS Processor,
                    (case when ((b.SMANUFACTURER is null) or (b.SMANUFACTURER = ''))
                        then ifnull((select MacAddresses.CompanyName from "
                        .$this->ocsDbName
                        .".MacAddresses where
                        ((MacAddresses.MacAddress like concat('%',substr(n.MACADDR,1,8),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(n.MACADDR,1,11),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(n.MACADDR,1,14),'%')))),
                        'Private') else b.SMANUFACTURER end) AS Brand,
                    500 as Capacity")
                ->where('n.STATUS', 'UP')
                ->where('tcl.CLIENTID', auth('api')->user()->userClientLink->ClientId)
                ->groupByRaw('1,2,3,4,5,6,7,8,9,11,12,14')->get()->groupBy('Tag');

            $networkDiscoveryCount = 0;

            foreach($networkDiscoveryAgents as $data) {
                $networkDiscoveryCount += count($data);
            }

            $subscriptionConnectorsCount = DB::connection('mysql_sip')
                ->table(config('database.connections.mysql.database').'.Client as c')
                ->leftJoin(
                    'v_SipClientTenant as sct',
                    'sct.ClientId',
                    'c.ClientId')
                ->selectRaw(
                    'count(sct.ProductId) as TotalCount,
                    sum(
                        CASE
                            WHEN (sct.ProductTenantId IS NOT NULL OR sct.ProductTenantId != "")
                                AND (sct.ConnectionStatus IS NOT NULL OR sct.ConnectionStatus = "Active")
                            THEN 1
                            ELSE 0
                        END
                    ) as ConnectionCount'
                )
                ->where('c.ClientStatus', Client::ACTIVE)
                ->where('sct.ClientId', $this->userClientLink->ClientId)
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
            $user = auth('api')->user();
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
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as VersionNumber
                ', ['Host Name','Serial Number' , 'Mac Address', 'Product Version']);
                }, 'it');
            if ($request->has('filterModel') && count($request['filterModel'])) {
                $query = self::addTextFilter($request, $query);
            }

            if ($request->has('sortModel') && count($request['sortModel'])) {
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

    public static function getUserGridState()
	{
		try {
            $user = auth('api')->user();
            $userId = $user->UserId;
            $data = DB::table('UserGridState')->where('UserId', $userId)
                        ->where('GridModule', UserGridState::ASSET_UPDATES)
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
            $previousGridVersion = UserGridState::where('UserId', $userId)
                ->orderByRaw('CAST(UserGridVersion AS DECIMAL(10,2)) DESC')
                ->value('UserGridVersion');
            if ($request->has('Default') && $request->Default) {
                UserGridState::where('UserId', $userId)->where('GridModule', UserGridState::ASSET_UPDATES)
                    ->where('Status', ACTIVE)->update(['Status' => UserGridState::INACTIVE]);
                UserGridState::where('UserId', $userId)->where('GridModule', UserGridState::ASSET_UPDATES)
                    ->where('UserGridVersion', '1.0')->update(['Status' => UserGridState::ACTIVE]);
            } else {
                if ($previousGridVersion !== null) {
                    // Convert the version to a float, add 1, and format it back to a string
                    UserGridState::where('UserId', $userId)->where('GridModule', UserGridState::ASSET_UPDATES)
                            ->where('Status', ACTIVE)->update(['Status' => UserGridState::INACTIVE]);
                    $newGridVersion = number_format((float)$previousGridVersion + 1, 1, '.', '');
                } else {
                    // If there is no existing version, start with 1.0
                    $newGridVersion = '1.0';
                }

                // Define a descriptive name for the user's grid
                $userGridName = 'UserGrid_' . $userId . '_Version_' . $newGridVersion;
                $data = [
                    'UserId' => $userId,
                    'ClientId' => $userClient->ClientId,
                    'GridModule' => UserGridState::ASSET_UPDATES,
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

    private static function addTextFilter($request, $query)
    {
        try {
            // Process each filter
            foreach ($request->filterModel as $column => $filter) {
                if (($filter['filterType'] === 'text' && !array_key_exists('filter', $filter)) || ($filter['filterType'] === 'date' && !array_key_exists('filter', $filter))) {
                    $query->where(function ($q) use ($filter, $column) {
                        $first = true;
                        $index = 1;
                        while (isset($filter["condition{$index}"])) {
                            $condition = $filter["condition{$index}"];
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
                } elseif (($filter['filterType'] === 'text' && array_key_exists('filter', $filter)) || ($filter['filterType'] === 'date' && array_key_exists('filter', $filter))) {
                    $query->where(function ($q) use ($filter, $column) {
                        self::applyTextFilter($q, $filter, $column);
                    });
                }
            }
            return $query;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function applyTextFilter($query, $condition, $column, $operator = 'AND')
    {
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
                            $query->whereDate($column, '=', $condition['dateFrom'], $operator);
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
                        $query->whereBetween($column, [$condition['dateFrom'], $condition['dateTo']], $operator);
                        break;
                    case 'lessThan':
                        $query->whereDate($column, '<', $condition['dateFrom'], $operator);
                        break;
                    case 'greaterThan':
                        $query->whereDate($column, '>', $condition['dateFrom'], $operator);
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
