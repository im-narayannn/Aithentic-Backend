<?php

namespace Aithentic\Dashboard\Services\v8;

use App\Http\Controllers\Controller;
use DateTime;
use Exception;
use App\Models\Brand;
use App\Models\Clients\Client;
use App\Models\Clients\ClientMessage;
use App\Models\Clients\ClientRole;
use App\Models\Company\Company;
use App\Models\Company\CompanyBrand;
use App\Models\Company\CompanyClientLink;
use App\Models\Contract\Contract;
use App\Models\Contract\ContractItemTech;
use App\Models\Currency;
use App\Models\Message\Message;
use App\Models\Technology\BrandProductMaster;
use App\Models\Technology\CostType;
use App\Models\Technology\ItemTech;
use App\Models\Technology\PaymentPeriod;
use App\Models\Technology\TechCost;
use App\Models\Technology\TechCostItemTechLink;
use App\Services\arguments;
use BadMethodCallException as GlobalBadMethodCallException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class Dashboard extends Controller
{
    /**
     * @var array
     */
    private $function = [
        'techGroup' => 'techGroup',
        'techGroupPartners' => 'techGroupPartners',
        'sharedTech' => 'sharedTech',
        'requestAction' => 'requestAction'
        ];

    /**
     * @var arguments
     */
    private $args =[];

    /**
     * @var object
     */
    protected $user;

    /**
     * @var object
     */
    protected $clientId;

    /**
     * @var string
     */
    protected $clientRole;

    /**
     * @var null|boolean
     */
    protected $refresh;

    /**
     * @var object
     */
    protected $request;

    /**
     * @var string
     */
    protected $action= '';

    /**
     * @var int
     */
    protected $limit= 6;
    /**
     * @var object
     */
    private $query;

    protected $totalMonths;

    /**
     * @var arraysharedTech
     */
    private $methods = ['sharedTech', 'techGroup', 'techTypes',
        'techAging', 'techAutoRenewForecast' , 'techForecastSpend'];

    /**
     * @var array
     */
    private $groups = ['shared_tech', 'tech_group', 'tech_types',
        'tech_aging', 'tech_auto_renew_forecast','tech_forecast_spend'];

    protected $allChart = false;

    /**
     * This method used to check method exists
     *
     * @param $method
     * @param $args
     * @return false|mixed
     */
    public function __call($method, $args)
    {
        if (!in_array($method, array_keys($this->method))) {
            throw new GlobalBadMethodCallException();
        }
        return call_user_func_array($this->function[$method], $args);
    }

    /**
     * This method used to perform request Action
     *
     * @param $action
     * @param $argument
     * @return mixed
     * @throws Exception
     */
    public function requestAction($action, $argument, $refresh = null)
    {
        $this->action = $action;
        $this->refresh = $refresh;
        $this->totalMonths = 61;
        if ($this->action != 'all') {
            $this->clientId = !empty($argument['clientId']) ? $argument['clientId'] : '';
            $this->user = !empty($argument['userId']) ? $argument['userId'] : (auth()->guest() ? '' : auth('api')->user()->UserId);
            $this->clientRole = !empty($argument['clientRole']) ? $argument['clientRole'] : '';
            $this->request = !empty($argument['request']) ? $argument['request'] : '';
        }

        switch ($this->action) {
            case 'sharedTech':
                $response = $this->sharedTech();
                break;
            case 'techGroup':
                $response = $this->techGroup($this->clientId);
                break;
            case 'techGroupPartners':
                $response = $this->techGroupPartners($this->clientRole, $this->clientId);
                break;
            case 'techTypes':
                $response = $this->techTypes($this->clientRole, $this->clientId);
                break;
            case 'techAging':
                $response = $this->techAging($this->clientRole, $this->clientId);
                break;
            case 'techTypesLocation':
                $response = $this->techTypesLocation($this->request);
                break;
            case 'sharedMsgDrillDown':
                $response = $this->sharedMsgDrillDown($this->request);
                break;
            case 'sharedTechDrillDown':
                $response = $this->sharedTechDrillDown($this->request);
                break;
            case 'techAgingManufacturer':
                $response = $this->techAgingManufacturer($this->request);
                break;
            case 'techAgingManufacturerOrders':
                $response = $this->techAgingManufacturerOrders($this->request);
                break;
            case 'techForecastSpend':
                $response = $this->techForecastSpend($this->clientId);
                break;
            case 'techForecastSpendManufacturer':
                $response = $this->techForecastSpendManufacturer($this->request, $this->clientId);
                break;
            case 'techForecastSpendModel':
                $response = $this->techForecastSpendModel($this->request, $this->clientId);
                break;
            case 'techAutoRenewForecast':
                $response = $this->techAutoRenewForecast($this->clientId);
                break;
            case 'techAutoRenewForecastManufacturer':
                $response = $this->techAutoRenewForecastManufacturer($this->request, $this->clientId);
                break;
            case 'techAutoRenewForecastModel':
                $response = $this->techAutoRenewForecastModel($this->request, $this->clientId);
                break;
            case 'assetsByLocations':
                $response = $this->getAssetsCountByLocation($this->clientRole, $this->clientId);
                break;
            default:
                $this->allChart = true;
                $response = $this->allCharts($argument);
                break;
        }
        return $response;
    }

    /**
     *  This would be use for all chart api
     * @return mixed
     * @throws Exception
     */
    private function allCharts($arguments)
    {
        $statement = $this->prepareRequest($arguments);
        return $this->requestAction($arguments['chartName'], $statement);
    }

    /**
     *  This used to prepare the array of request object.
     *
     * @param $arguments
     * @return array
     */
    private function prepareRequest($arguments)
    {
        return [
            'clientId' => auth('api')->user()->userClientLink->ClientId,
            'clientRole' => !empty($arguments['clientRole']) ? $arguments['clientRole'] : '',
            'request' => $arguments,
        ];
    }
    /**
     * Technology group chart
     */
    private function techGroup($clientId)
    {
        try {
            if (Redis::exists(TECH_GROUP_CHART . $clientId) && !$this->refresh) {
                return json_decode(Redis::get(TECH_GROUP_CHART . $clientId));
            }
            $contracts = Contract::where(fn($q) => $q->where('ClientIdTo', $clientId)
                ->orWhere('ClientIdFrom', $clientId))
                            ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                            ->pluck('ContractId')->toArray();
            $itemIds = ContractItemTech::whereIn('ContractId', $contracts)
                            ->where('ContractItemTechStatus', ContractItemTech::ACTIVE)->pluck('ItemTechId')
                            ->toArray();
            $clientRole = Client::where('ClientId', $clientId)->first()->RoleId;
            $lifeCycleStatus = DB::table('LifeCycleStatus')
                ->whereNotIn('LifeCycleStatusName',
                [
                    'Deleted', 'Inactive', 'Disposed', 'Pending Inactive', 'Cancelled'
                ])
                ->pluck('LifeCycleStatusName')->toArray();
            $totalTechs = DB::table('v_ItemTech')->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                                        ->when($clientRole === ClientRole::ENDUSER || $clientRole === ClientRole::ADMIN, fn($q) => $q->where('ClientId', $clientId))
                                        ->where('ItemTechStatus', ACTIVE)
                                        ->when($clientRole !== ClientRole::ENDUSER && $clientRole !== ClientRole::ADMIN, fn($q) => $q->whereIn('ItemTechId', $itemIds))
                                        ->count();
            $groups = DB::table('v_screen_1_Technology_SubGroups')
                          ->where('ParentGroupName', '')
                          ->pluck('GroupName', 'TechGroupId');
            $childGroups = DB::table('v_screen_1_Technology_SubGroups')->where('ParentGroupName', '<>', '')
                        ->get();
            if ($totalTechs) {
                $res = $this->fetchChild($groups, $totalTechs, $clientRole, $itemIds ?? null, $clientId, $childGroups);
            } else {
                $res = [];
            }
            $resp = new \stdClass;
            $resp->name = 'Total Assets';
            $resp->value = $totalTechs;
            $resp->children = $res;

            Redis::set(TECH_GROUP_CHART . $clientId, json_encode($resp));
            return json_decode(Redis::get(TECH_GROUP_CHART . $clientId));

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * tech group chart for partners
     */
    private function techGroupPartners($clientRoleId, $clientId)
    {
        try {
            if (Redis::exists(TECH_GROUP_CHART . $clientId) && !$this->refresh) {
                return json_decode(Redis::get(TECH_GROUP_CHART . $clientId));
            }

            $contracts = Contract::where(fn($q) => $q->where('ClientIdTo', $clientId)
                ->orWhere('ClientIdFrom', $clientId))
                            ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                            ->pluck('ContractId')->toArray();
            $itemIds = ContractItemTech::whereIn('ContractId', $contracts)
                            ->where('ContractItemTechStatus', 'Active')->pluck('ItemTechId')
                            ->toArray();
            $lifeCycleStatus = DB::table('LifeCycleStatus')
                ->whereNotIn('LifeCycleStatusName', ['Deleted', 'Inactive', 'Disposed', 'Pending Inactive', 'Cancelled'])
                ->pluck('LifeCycleStatusName')->toArray();
            $totalTechs = DB::table('v_ItemTech')
                ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                ->whereIn('ItemTechId', $itemIds)
                ->where('ItemTechStatus', ACTIVE)
                ->count();
            $groups = DB::table('v_screen_1_Technology_SubGroups')->where('ParentGroupName', '')
                ->pluck('GroupName', 'TechGroupId');
            $childGroups = DB::table('v_screen_1_Technology_SubGroups')->where('ParentGroupName', '<>', '')
                ->get();
            if ($totalTechs) {
                $res = $this->fetchChild($groups, $totalTechs, $clientRoleId, $itemIds ?? null, $clientId, $childGroups);
            } else {
                $res = [];
            }
            $resp = new \stdClass;
            $resp->name = 'Total Assets';
            $resp->value = $totalTechs;
            $resp->children = $res;

            Redis::set(TECH_GROUP_CHART . $clientId, json_encode($resp));
            return json_decode(Redis::get(TECH_GROUP_CHART . $clientId));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * fetch all the child groups
     */
    private function fetchChild($groups, $totalTechs, $clientRoleId, $itemIds, $clientId, $childGroups)
    {

        try {
            $res = array();
            if (!$groups) {
                return null;
            }
            foreach ($groups as $id => $groupName) {
                $childGroup = $childGroups
                    ->where('ParentGroupName', $groupName)
                    ->pluck('GroupName', 'TechGroupId');
                    $resChild = $this->fetchChild($childGroup, $totalTechs, $clientRoleId, $itemIds, $clientId, $childGroups);
                    $child = new \stdClass;
                    $child->name = $groupName;
                    $child->value = DB::table('v_ItemTech')
                    ->whereNotIn('LifeCycleStatusName', ['Deleted', 'Inactive', 'Disposed', 'Pending Inactive', 'Cancelled'])
                    ->where(['TechGroupId' => $id])
                    ->where('ItemTechStatus', ACTIVE)
                    ->when($clientRoleId == ClientRole::ENDUSER || $clientRoleId == ClientRole::ADMIN, fn($q) => $q->where('ClientId', $clientId))
                    ->when($clientRoleId != ClientRole::ENDUSER && $clientRoleId != ClientRole::ADMIN, fn($q) => $q->whereIn('ItemTechId', $itemIds))->count();
                if (!$resChild) {
                    $child->value = $child->value;
                } else {
                    $assets = 0;
                    foreach ($resChild as $val) {
                        $assets += $val->value;
                    }
                    $child->value = $child->value + $assets;

                    if($child->value != 0)
                    {
                        $child->children = $resChild;
                    }
                }
                if($child->value)

                array_push($res, $child);
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * tech types chart
     */
    private function techTypes($clientRoleId, $clientId)
    {
        try {
            if (Redis::exists('techTypeChart:' . $clientId) && !$this->refresh) {
                return json_decode(Redis::get('techTypeChart:' . $clientId));
            }

            $lifeCycleStatus = DB::table('LifeCycleStatus')
                ->whereNotIn('LifeCycleStatusName', ['Deleted', 'Inactive', 'Disposed', 'Pending Inactive', 'Cancelled'])
                ->pluck('LifeCycleStatusName')->toArray();
            if ($clientRoleId == ClientRole::ENDUSER || $clientRoleId == ClientRole::ADMIN) {
                $techs = DB::table('v_ItemTech')->where('ClientId', $clientId)
                    ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                    ->where('ItemTechStatus', ACTIVE)
                    ->get()->toArray();
            } else {
                $contracts = Contract::where(fn($q) =>
                            $q->where('ClientIdTo', $clientId)
                            ->orWhere('ClientIdFrom', $clientId))
                            ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                            ->pluck('ContractId')->toArray();
                $itemIds = ContractItemTech::whereIn('ContractId', $contracts)
                            ->where('ContractItemTechStatus', 'Active')->pluck('ItemTechId')
                            ->toArray();
                $techs = DB::table('v_ItemTech')->whereIn('ItemTechId', $itemIds)
                    ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                    ->where('ItemTechStatus', ACTIVE)
                    ->get()->toArray();
            }
            $techTypes = DB::table('TechTypes')->pluck('TechType')->toArray();
            $res = array();
            foreach (array_unique($lifeCycleStatus) as $status) {
                $itemsAccStatus = array_filter($techs, fn ($elem) => $elem->LifeCycleStatusName == $status);
                $itemsCount =  array();
                foreach ($techTypes as $types) {
                    array_push(
                        $itemsCount,
                        count(array_filter($itemsAccStatus, fn ($elem) => $elem->TechType == $types))
                    );
                }
                array_push(
                    $res,
                    [$status, ...$itemsCount]
                );
            }
            Redis::set(
                'techTypeChart:' . $clientId,
                json_encode(['TechTypes' => $techTypes, 'data' => $res])
            );
            return json_decode(Redis::get('techTypeChart:' . $clientId));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * chart data on click of tech types
     */
    private function techTypesLocation($req)
    {
        try {
            $itemIds = [];
            $clientId = auth('api')->user()->userClientLink->ClientId;
            if ($req->ClientRole != ClientRole::ENDUSER && $req->ClientRole != ClientRole::ADMIN) {
                $contracts = Contract::where(fn($q) =>
                            $q->where('ClientIdTo', $clientId)->orWhere('ClientIdFrom', $clientId))
                            ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                            ->pluck('ContractId')->toArray();
                $itemIds = ContractItemTech::whereIn('ContractId', $contracts)
                            ->where('ContractItemTechStatus', 'Active')->pluck('ItemTechId')
                            ->toArray();

                return DB::table('v_ItemTech as it')->selectRaw('count(*) as value, GroupName as x')
                            ->whereIn('ItemTechId', $itemIds)
                            ->where('ItemTechStatus', ACTIVE)
                            ->where(['LifeCycleStatusName' => $req->Status, 'TechType' => $req->TechType])
                            ->groupByRaw('2')
                            ->orderBy('value', 'desc')
                            ->get()->toArray();
            } else {
                return DB::table('v_ItemTech as it')->selectRaw('count(*) as value, lt.LocationTypeName as x')
                            ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
                            ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                            ->where('ClientId', $clientId)
                            ->where('ItemTechStatus', ACTIVE)
                            ->where(['LifeCycleStatusName' => $req->Status, 'TechType' => $req->TechType])
                            ->groupByRaw('2')
                            ->orderBy('value', 'desc')
                            ->get()->toArray();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * chart data on click of tech types
     */
    private function getAssetsCountByLocation($clientRoleId, $clientId)
    {
        try {
            $itemIds = [];
            $lifeCycleStatus = DB::table('LifeCycleStatus')
                ->whereNotIn('LifeCycleStatusName',
                [
                    'Deleted', 'Inactive', 'Disposed', 'Pending Inactive', 'Cancelled'
                ])
                ->pluck('LifeCycleStatusName')->toArray();
            if ($clientRoleId != ClientRole::ENDUSER && $clientRoleId != ClientRole::ADMIN) {
                $contracts = Contract::where(fn($q) =>
                            $q->where('ClientIdTo', $clientId)->orWhere('ClientIdFrom', $clientId))
                            ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                            ->pluck('ContractId')->toArray();
                $itemIds = ContractItemTech::whereIn('ContractId', $contracts)
                            ->where('ContractItemTechStatus', 'Active')->pluck('ItemTechId')
                            ->toArray();

                return DB::table('v_ItemTech as it')->selectRaw('count(ItemTechId) as value, lt.LocationTypeName as x')
                            ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
                            ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                            ->whereIn('ItemTechId', $itemIds)
                            ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                            ->where('ItemTechStatus', ACTIVE)
                            ->groupByRaw('2')
                            ->get()->toArray();
            } else {
                return DB::table('v_ItemTech as it')->selectRaw('count(ItemTechId) as value, lt.LocationTypeName as x')
                            ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
                            ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                            ->where('ClientId', $clientId)
                            ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                            ->where('ItemTechStatus', ACTIVE)
                            ->groupByRaw('2')
                            ->get()->toArray();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * shared technology chart
     */
    private function sharedTech()
    {
        try {
            if (Redis::exists('sharedTechChart:' . $this->clientId . ',' . $this->user) && !$this->refresh) {
                return json_decode(Redis::get('sharedTechChart:' . $this->clientId . ',' . $this->user));
            }
            // get client roles end user
            $this->query  = Client::where('ClientId', $this->clientId)->first();
            if ($this->query->RoleId == ClientRole::ENDUSER) {
                $isExist = [ClientRole::ENDUSER, ClientRole::ADMIN];
            } else {
                $isExist = [ClientRole::SUPPORTPARTNER, ClientRole::MANUFACTURER, ClientRole::SUPPLIER, ClientRole::ADMIN];
            }
            $clientRoles = ClientRole::whereNotIn(
                'ClientRoleId',
                $isExist
            )->pluck(
                'ClientRoleName',
                'ClientRoleId'
            )->toArray(); // mani, support, supliers
            // get contracts which have been created by me and which are active, accpted and reactivated
            $contracts = $this->getPartnerNames($this->clientId, $this->query->RoleId);
            // get messages list that I have sent

            $res = array();
            $companyClient = array();
            $messages = Message::join(
                'ClientMessageLink as cml',
                'cml.ClientMessageId',
                '=',
                'ClientMessage.ClientMessageId'
            )
                ->leftjoin('ClientMessageItemTech as cmi', 'ClientMessage.ClientMessageId', '=', 'cmi.ClientMessageId')
                ->leftjoin('ItemTech as it', 'it.ItemTechId', '=', 'cmi.ItemTechId')
                ->leftjoin('TechGroup as tg', 'tg.TechGroupId', '=', 'it.TechGroupId')
                ->where('ClientMessage.UserId', $this->user)
                ->whereNotIn('cml.ClientMessageLinkId', deletedMessages($this->user))
                ->distinct()
                ->select('tg.GroupName', 'ClientMessage.ClientMessageId', 'cml.ClientId')->get();

            if ($this->query->RoleId === ClientRole::ENDUSER) {
                foreach ($clientRoles as $roleId => $roleName) {
                    $contractTypeId = DB::table('ContractType')
                        ->where('ClientRoleIdTo', $roleId)
                        ->orWhere('ClientRoleIdFrom', $roleId)
                        ->pluck('ContractTypeId')->toArray();
                    $contractsArray = $contracts->whereIn('ContractTypeId', $contractTypeId)
                        ->pluck('ClientIdTo', 'ContractId')->toArray();
                    $itemIds = ContractItemTech::whereIn('ContractId', array_keys($contractsArray))
                        ->where('ContractItemTechStatus', 'Active')->pluck('ItemTechId')
                        ->toArray();
                    $techs = DB::table('v_ItemTech')
                        ->whereIn('ItemTechId', $itemIds)
                        ->where('ItemTechStatus', ACTIVE)
                        ->whereNotIn('LifeCycleStatusName', ['Deleted', 'Inactive', 'Disposed', 'Pending Inactive', 'Cancelled'])
                        ->pluck('ItemTechId')->toArray();
                    $techs = count(array_unique($techs));
                    // filter messages acc to filtered users
                    $messagesCount = count($messages->whereIn('ClientId', array_values($contractsArray))->toArray());
                    array_push($res, [$roleName, $techs, $messagesCount]);
                }
            } else {
                foreach (array_keys($contracts) as $contract) {
                    $companyName = CompanyClientLink::where('CompanyClientLink.ClientId', $contract)
                                                ->join('Company as c', 'c.CompanyId', '=', 'CompanyClientLink.CompanyId')
                                                ->first()->CompanyName;

                    array_push($res, [$companyName, count($contracts[$contract]), $messages->where('ClientId', '=', $contract)->count()]);
                    $companyClient[$companyName] = $contract;
                }
            }
            Redis::set(
                'sharedTechChart:' . $this->clientId . ',' . $this->user,
                json_encode(['Roles' => array_values($clientRoles), 'data' => $res, 'Client' => $companyClient])
            );
            return json_decode(Redis::get('sharedTechChart:' . $this->clientId . ',' . $this->user));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $clientId, $clientRole, $contractTypeId
     * @return array|object
     *
     *
     */
    private function getPartnerNames($clientId, $clientRole)
    {
        try {
            if ($clientRole === ClientRole::ENDUSER) {
                return Contract::where(fn($q) => $q->where('ClientIdFrom', $clientId)->orWhere('ClientIdTo', $clientId))->whereIn(
                    'ContractStatusId',
                    [Contract::ACTIVE, Contract::REACTIVATED]
                )->select('ContractId', 'ContractStatusId', 'ContractTypeId', 'ClientIdTo')->get();
            } else {
                return Contract::whereIn(
                    'ContractStatusId',
                    [Contract::ACTIVE, Contract::REACTIVATED]
                )->join('ContractItemTech as cit', 'cit.ContractId', '=', 'Contract.ContractId')
                ->distinct()
                ->selectRaw('cit.ItemTechId, (CASE WHEN ClientIdFrom = ? THEN ClientIdTo WHEN ClientIdTo = ? THEN ClientIdFrom END) as ClientId', [$clientId, $clientId])
                ->where('cit.ContractItemTechStatus', '<>', ContractItemTech::DELETED)
                ->get()
                ->where('ClientId', '!=', null)
                ->groupBy('ClientId')->toArray();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * shared technology drill down
     */
    private function sharedTechDrillDown($req)
    {
        try {
            // get client roles
            $clientRoleId = ClientRole::where('ClientRoleName', $req->ClientRoleName)->first()->ClientRoleId;
            $contractTypeIds = DB::table('ContractType')
            ->where('ClientRoleIdTo', $clientRoleId)
                ->orWhere('ClientRoleIdFrom', $clientRoleId)
                ->pluck('ContractTypeId')->toArray();
            $res = array();
            if ($clientRoleId != ClientRole::ENDUSER) {
                // get contracts which have been created by me and which are active, accpted and reactivated
                $contracts = Contract::where('ClientIdFrom', auth('api')->user()->userClientLink->ClientId)
                    ->whereIn('ContractTypeId', $contractTypeIds)
                    ->join('Company as c', 'Contract.CompanyIdTo', '=', 'c.CompanyId')
                    ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                    ->selectRaw('ContractId, ContractStatusId, c.CompanyId, c.CompanyName')->get()->groupBy('CompanyName');
                foreach ($contracts as $companyName => $contract) {
                    $contractItemTech = ContractItemTech::whereIn(
                        'ContractId',
                        array_map(fn($el) => $el['ContractId'], $contract->toArray())
                    )
                        ->where('ContractItemTechStatus', '<>', ContractItemTech::DELETED)
                        ->distinct()->pluck('ItemTechId')->toArray();
                    $data = new \stdClass;
                    $data->x = $companyName;
                    $data->value = count($contractItemTech);
                    $data->ItemTechIds = $contractItemTech;
                    array_push($res, $data);
                }
            } else {
                //company name required from front end
                $contracts = Contract::where('ClientIdTo', auth('api')->user()->userClientLink->ClientId)
                    ->join('Contract.CompanyIdFrom', '=', 'Company.CompanyId')
                    ->where('Company.CompanyName', $req->CompanyName)
                    ->whereIn('ContractTypeId', $contractTypeIds)
                    ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                    ->pluck('ContractId')->toArray();

                $contractItemTech = ContractItemTech::whereIn('ContractId', $contracts)
                    ->join('ItemTech as it', 'it.ItemTechId', '=', 'ContractItemTech.ItemTechId')
                    ->join('TechGroup as tg', 'it.TechGroupId', '=', 'tg.TechGroupId')
                    ->distinct()
                    ->where('ContractItemTechStatus', '<>', ContractItemTech::DELETED)
                    ->select('it.ItemTechId', 'tg.GroupName')
                    ->get()->groupBy('GroupName')->toArray();
                foreach (array_keys($contractItemTech) as $group) {
                    $items = $contractItemTech[$group];
                    $data = new \stdClass;
                    $data->x = $group;
                    $data->value = count($items);
                    $data->ItemTechIds = $items;
                    array_push($res, $data);
                }
            }
            usort($res, fn($a, $b) => $a->value <=> $b->value);
            return $res;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * shared message drill down
     */
    private function sharedMsgDrillDown($req)
    {
        try {
            $clientRoleId = ClientRole::where('ClientRoleName', $req->ClientRoleName)->first()->ClientRoleId;
            // get messages list that I have sent
            if ($clientRoleId != ClientRole::ENDUSER) {
                return Message::where('ClientMessage.UserId', auth('api')->user()->UserId)
                    ->join('ClientMessageLink as cml', 'cml.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
                    ->join('Client as cl', 'cl.ClientId', '=', 'cml.ClientId')
                    ->join('CompanyClientLink as ccl', 'ccl.ClientId', '=', 'cl.ClientId')
                    ->join('Company as c', 'c.CompanyId', '=', 'ccl.CompanyId')
                    ->join('Contract as co', fn($q) => $q->on('co.ClientIdTo', '=', 'cl.ClientId')->orOn('co.ClientIdFrom', '=', 'cl.ClientId'))
                    ->where('cl.RoleId', $clientRoleId)
                    ->whereIn('co.ContractStatusId', [Contract::ACTIVE])
                    ->whereNotIn('cml.ClientMessageLinkId', deletedMessages(auth('api')->user()->UserId))
                    ->selectRaw('c.CompanyName as x, count(distinct cml.ClientMessageId) as value')
                    ->orderBy('value', 'desc')
                    ->groupByRaw('1')
                    ->get()->toArray();
                } else {
                    //Company name required from front end
                    $companyId = Company::where('CompanyName', $req->CompanyName)->first()->CompanyId;
                    $clientId = CompanyClientLink::join('Client as c', 'CompanyClientLink.ClientId', '=', 'c.ClientId')
                        ->where(['CompanyId' => $companyId, 'RoleId' => ClientRole::ENDUSER])
                        ->first()->ClientId;
                    return Message::where('ClientMessage.UserId', auth('api')->user()->UserId)
                                    ->join('ClientMessageLink as cml', 'cml.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
                                    ->leftjoin('ClientMessageItemTech as cmi', 'ClientMessage.ClientMessageId', '=', 'cmi.ClientMessageId')
                                    ->leftjoin('ItemTech as it', 'it.ItemTechId', '=', 'cmi.ItemTechId')
                                    ->leftjoin('TechGroup as tg', 'tg.TechGroupId', '=', 'it.TechGroupId')
                                    ->join('Client as cl', 'cl.ClientId', '=', 'cml.ClientId')
                                    ->join('Contract as co', fn($q) => $q->on('co.ClientIdTo', '=', 'cl.ClientId')->orOn('co.ClientIdFrom', '=', 'cl.ClientId'))
                                    ->where('cl.RoleId', $clientRoleId)
                                    ->where('cml.ClientId', $clientId)
                                    ->whereIn('co.ContractStatusId', [Contract::ACTIVE])
                                    ->whereNotIn('cml.ClientMessageLinkId', deletedMessages(auth('api')->user()->UserId))
                                    ->selectRaw('tg.GroupName as x, count(distinct cml.ClientMessageId) as value')
                                    ->orderBy('value', 'desc')
                                    ->groupByRaw('1')->get()->toArray();
                }
            } catch (\Exception $e) {
                throw new Exception($e->getMessage());//NOSONAR
        }
    }

    /**
     * tech aging chart
     */
    private function techAging($clientRoleId, $clientId)
    {
        try {
            if (Redis::exists('techAgingChart:' . $clientId) && !$this->refresh) {
                return json_decode(Redis::get('techAgingChart:' . $clientId));
            }

            $lifeCycleStatus = DB::table('LifeCycleStatus')
                ->whereNotIn('LifeCycleStatusName', ['Deleted', 'Inactive', 'Disposed', 'Pending Inactive', 'Cancelled'])
                ->pluck('LifeCycleStatusName')->toArray();
            if ($clientRoleId == ClientRole::ENDUSER || $clientRoleId == ClientRole::ADMIN) {
                $techs = DB::table('v_ItemTech')
                                    ->selectRaw('ItemTechId, TechType, year(PurchaseDt) as PurchaseDt')
                                    ->where('ClientId', $clientId)
                                    ->where('ItemTechStatus', ACTIVE)
                                    ->whereBetween('PurchaseDt', [
                                        date('Y-m-d', strtotime('-10 year')),
                                        date('Y').'-12-31'])
                                    ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                                    ->orderBy('PurchaseDt', 'asc')
                                    ->get()->groupBy('PurchaseDt');
            } else {
                $contracts = Contract::where(fn($q) => $q->where('ClientIdTo', $clientId)
                            ->orWhere('ClientIdFrom', $clientId))
                            ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                            ->pluck('ContractId')->toArray();
                $itemIds = ContractItemTech::whereIn('ContractId', $contracts)
                            ->where('ContractItemTechStatus', 'Active')->pluck('ItemTechId')
                            ->toArray();
                $techs = DB::table('v_ItemTech')
                            ->selectRaw('ItemTechId, TechType, year(PurchaseDt) as PurchaseDt')
                            ->whereIn('ItemTechId', $itemIds)
                            ->where('ItemTechStatus', ACTIVE)
                            ->whereBetween('PurchaseDt', [
                                date(
                                    'Y-m-d',
                                    strtotime('-10 year')
                                ),
                                date('Y').'-12-31'])
                            ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                            ->orderBy('PurchaseDt', 'asc')
                            ->get()->groupBy('PurchaseDt');
            }
            $techTypes = DB::table('TechTypes')->pluck('TechType')->toArray();
            $res = array();
            foreach ($techs as $purchaseDate => $tech) {
                $itemsCount =  array();
                foreach ($techTypes as $types) {
                    array_push(
                        $itemsCount,
                        count(array_filter(
                            $tech->toArray(),
                            fn ($elem) => $elem->TechType == $types
                        ))
                    );
                }
                array_push($res, [$purchaseDate, ...$itemsCount]);
            }
            Redis::set('techAgingChart:' . $clientId, json_encode(['TechTypes' => $techTypes, 'data' => $res]));
            return json_decode(Redis::get('techAgingChart:' . $clientId));
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());//NOSONAR
        }
    }

    /**
     * chart data on click of tech aging
     */
    private function techAgingManufacturer($req)
    {
        try {
            $lifeCycleStatus = DB::table('LifeCycleStatus')
                ->whereNotIn('LifeCycleStatusName', ['Deleted', 'Inactive', 'Disposed', 'Pending Inactive', 'Cancelled'])
                ->pluck('LifeCycleStatusName')->toArray();
            $clientId = auth('api')->user()->userClientLink->ClientId;
            if ($req->ClientRole == ClientRole::ENDUSER || $req->ClientRole == ClientRole::ADMIN) {
                $itemIds = DB::table('v_ItemTech')
                                ->where('ClientId', $clientId)
                                ->where('ItemTechStatus', ACTIVE)
                                ->whereRaw('year(PurchaseDt) = ?', [$req->Year])
                                ->where('TechType', $req->TechType)
                                ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                                ->pluck('ItemTechId')->toArray();
                $res = DB::table('v_ItemTech')->selectRaw('count(*) as value, BrandName as x')
                    ->whereIn('ItemTechId', $itemIds)
                    ->groupByRaw('2')
                    ->orderBy('value', 'desc')
                    ->limit(10)
                    ->get();
                $res->transform(function ($el) {
                    $brandId = Brand::where('BrandName', $el->x)->first()->BrandId;
                    $companyId = CompanyBrand::where('BrandId', $brandId)->first()->CompanyId;
                    $companyName = Company::find($companyId)->CompanyName;
                    $el->x = $companyName;
                    return $el;
                });
            } else {
                $contracts = Contract::where(fn($q) => $q->where('ClientIdTo', $clientId)->orWhere('ClientIdFrom', $clientId))
                            ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                            ->pluck('ContractId')->toArray();
                $itemIds = ContractItemTech::whereIn('ContractId', $contracts)
                            ->where('ContractItemTechStatus', 'Active')->pluck('ItemTechId')
                            ->toArray();

                $res = DB::table('v_ItemTech')->selectRaw('count(*) as value, GroupName as x')
                            ->whereIn('ItemTechId', $itemIds)
                            ->where('ItemTechStatus', ACTIVE)
                            ->whereRaw('year(PurchaseDt) = ?', [$req->Year])
                            ->where('TechType', $req->TechType)
                            ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                            ->groupByRaw('2')
                            ->orderBy('value', 'desc')
                            ->limit(10)
                            ->get();
            }

            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * chart data on click of tech aging manufacturer
     */
    private function techAgingManufacturerOrders($req)
    {
        try {
            $lifeCycleStatus = DB::table('LifeCycleStatus')
                ->whereNotIn('LifeCycleStatusName', ['Deleted', 'Inactive', 'Disposed', 'Pending Inactive', 'Cancelled'])
                ->pluck('LifeCycleStatusName')->toArray();
            $clientId = auth('api')->user()->userClientLink->ClientId;
            if ($req->ClientRole == ClientRole::ENDUSER || $req->ClientRole == ClientRole::ADMIN) {
                $companyId = Company::where('CompanyName', $req->CompanyName)->first()->CompanyId;
                $brandIds = CompanyBrand::where('CompanyId', $companyId)->pluck('BrandId')->toArray();
                            return DB::table('v_ItemTech')->selectRaw('count(*) as value, (case when (bpm.ProductDescription is not null or bpm.ProductDescription != "") then concat(bpm.ProductId, " - (", bpm.ProductDescription, ")") else bpm.ProductId end) as x')
                                ->join('BrandProductMaster as bpm', 'bpm.BrandProductId', '=', 'v_ItemTech.BrandProductId')
                                ->where('v_ItemTech.ClientId', $clientId)
                                ->where('ItemTechStatus', ACTIVE)
                                ->whereIn('v_ItemTech.BrandId', $brandIds)
                                ->where('v_ItemTech.TechType', $req->TechType)
                                ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                                ->whereRaw('year(PurchaseDt) = ?', [$req->Year])
                                ->groupByRaw('2')
                                ->orderBy('value', 'desc')
                                ->get()->toArray();
            } else {
                $contracts = Contract::where(fn($q) =>
                            $q->where('ClientIdTo', $clientId)->orWhere('ClientIdFrom', $clientId))
                            ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                            ->pluck('ContractId')->toArray();
                $itemIds = ContractItemTech::whereIn('ContractId', $contracts)
                            ->where('ContractItemTechStatus', 'Active')->pluck('ItemTechId')
                            ->toArray();

                            return DB::table('v_ItemTech')->selectRaw('count(*) as value, (case when (bpm.ProductDescription is not null or bpm.ProductDescription != "") then concat(bpm.ProductId, " - (", bpm.ProductDescription, ")") else bpm.ProductId end) as x')
                            ->join('BrandProductMaster as bpm', 'bpm.BrandProductId', '=', 'v_ItemTech.BrandProductId')
                            ->whereIn('ItemTechId', $itemIds)
                            ->where('ItemTechStatus', ACTIVE)
                            ->where('GroupName', $req->GroupName)
                            ->whereIn('LifeCycleStatusName', $lifeCycleStatus)
                            ->whereRaw('year(PurchaseDt) = ?', [$req->Year])
                            ->groupByRaw('2')
                            ->orderBy('value', 'desc')
                            ->get()->toArray();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * forecast spend
     * @SuppressWarnings("php:S138")
     */
    private function techForecastSpend($clientId)
    {
        try {
            if (Redis::exists(TECH_FORECAST_CHART . $clientId) && !$this->refresh) {
                return json_decode(Redis::get(TECH_FORECAST_CHART . $clientId));
            }

            // Cache all currencies once
            $currencies = Currency::pluck('CurrencyValue', 'CurrencyId');

            // Setup month buckets
            $monthYear = [];
            $base = strtotime(date('Y-m',time()) . '-01 00:00:01');
            for ($i = 4; $i >= 1; $i--) {
                $key = date('m-Y', strtotime("-$i month", $base));
                $monthYear[$key] = [0, 0, 0];
            }
            for ($i = 0; $i < $this->totalMonths; $i++) {
                $key = date('m-Y', strtotime("+$i month", $base));
                $monthYear[$key] = [0, 0, 0];
            }

            // Process rows with cursor to reduce memory load
            DB::table('TechCost as tc')
                ->join('TechCostItemTechLink as link', 'link.TechCostId', '=', 'tc.TechCostId')
                ->join('v_ItemTech as item', 'item.ItemTechId', '=', 'link.ItemTechId')
                ->where('item.ClientId', $clientId)
                ->whereNotIn('item.LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::CANCELLEDNAME])
                ->where('item.ItemTechStatus', ACTIVE)
                ->select('tc.*')
                ->orderBy('tc.TechCostId') // Required to use cursor
                ->cursor()
                ->each(function ($tc) use (&$monthYear, $currencies) {
                    $currencyValue = 1 / ($currencies[$tc->BudgetCurrencyID] ?? 1);

                    $addValue = function ($dateStr, $index) use (&$monthYear, $tc, $currencyValue) {
                        $monthKey = date('m-Y', strtotime($dateStr));
                        if (isset($monthYear[$monthKey])) {
                            $monthYear[$monthKey][$index] += $tc->BudgetPaymentValue ? $tc->BudgetPaymentValue * $currencyValue : 0;
                        }
                    };

                    $addRecurring = function ($start, $interval, $index, $end = null) use (&$monthYear, $tc, $currencyValue) {
                        $current = new DateTime($start);
                        $endDate = $end ? new DateTime($end) : new DateTime(date('Y-m-d', strtotime('+'.$this->totalMonths.' months')));

                        while ($current <= $endDate) {
                            $monthKey = $current->format('m-Y');
                            if (isset($monthYear[$monthKey])) {
                                $monthYear[$monthKey][$index] += $tc->BudgetPaymentValue ? $tc->BudgetPaymentValue * $currencyValue : 0;
                            }
                            $current->modify("+$interval months");
                        }
                    };

                    // Open-ended (subscription)
                    if ($tc->CostTypeId == TechCost::OPENENDED) {
                        if ($tc->PaymentPeriodId == PaymentPeriod::ONCE && $tc->FirstPaymentDate) {
                            $addValue($tc->FirstPaymentDate, 1);
                        } elseif ($tc->PaymentPeriodId == PaymentPeriod::MONTHLY && $tc->FirstPaymentDate) {
                            $addRecurring($tc->FirstPaymentDate, 1, 1);
                        } elseif ($tc->PaymentPeriodId == PaymentPeriod::QUATERLY && $tc->FirstPaymentDate) {
                            $addRecurring($tc->FirstPaymentDate, 3, 1);
                        } elseif ($tc->PaymentPeriodId == PaymentPeriod::ANNUALLY && $tc->FirstPaymentDate) {
                            $addRecurring($tc->FirstPaymentDate, 12, 1);
                        }
                    }
                    // Fixed-term
                    else {
                        if ($tc->FirstPaymentDate && !$tc->LastPaymentDate) {
                            $addValue($tc->FirstPaymentDate, 2);
                        } elseif ($tc->FirstPaymentDate && $tc->LastPaymentDate) {
                            if ($tc->PaymentPeriodId == PaymentPeriod::ONCE) {
                                $addValue($tc->FirstPaymentDate, 2);
                            } elseif ($tc->PaymentPeriodId == PaymentPeriod::MONTHLY) {
                                $addRecurring($tc->FirstPaymentDate, 1, 2, $tc->LastPaymentDate);
                            } elseif ($tc->PaymentPeriodId == PaymentPeriod::QUATERLY) {
                                $addRecurring($tc->FirstPaymentDate, 3, 2, $tc->LastPaymentDate);
                            } elseif ($tc->PaymentPeriodId == PaymentPeriod::ANNUALLY) {
                                $addRecurring($tc->FirstPaymentDate, 12, 2, $tc->LastPaymentDate);
                            }
                        }
                        if ($tc->RenewalDate) {
                            $addValue($tc->RenewalDate, 2);
                        }
                    }
                });

            // Create chart data
            $maximum = 0;
            foreach ($monthYear as $monthY) {
                $maximum = max($maximum, $monthY[1] + $monthY[2]);
            }

            $res = [];
            foreach ($monthYear as $key => $monthY) {
                $subOther = $monthY[1] + $monthY[2];
                $percent = $maximum > 0 ? round(($subOther / $maximum) * 100, 2) : 0;
                $res[] = [$key, $percent, $monthY[1], $monthY[2]];
            }

            Redis::set(TECH_FORECAST_CHART . $clientId, json_encode($res));
            return json_decode(Redis::get(TECH_FORECAST_CHART . $clientId));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * forecast manufacturer spend
     */
    private function techForecastSpendManufacturer($req, $clientId)
    {
        try {
            $techCost = DB::table('TechCost as tc')
                ->join('TechCostItemTechLink as link', 'link.TechCostId', '=', 'tc.TechCostId')
                ->join('ItemTech as a1', 'a1.ItemTechId', '=', 'link.ItemTechId')
                ->join('LifeCycleStatus as a2', 'a2.LifeCycleStatusId', '=', 'a1.LifeCycleStatusId')
                ->where('a1.ClientId', $clientId)
                ->where('a1.ItemTechStatus', ACTIVE)
                ->whereNotIn('a2.LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::CANCELLEDNAME])
                ->when(
                    $req->CostType === 'AutoRenew',
                    fn($q) => $q->where('tc.CostTypeId', CostType::OPENENDED)
                )
                ->when(
                    $req->CostType === 'ManualRenew',
                    fn($q) => $q->whereIn('tc.CostTypeId', [
                        CostType::PURCHASED,
                        CostType::RENTED,
                        CostType::FIXEDLENGTH,
                    ])
                )
                ->select('tc.*')
                ->get();

            $monthYear = $req->MonthYear;
            $brandValue = array();
            foreach ($techCost as $tc) {
                $currencyValue = 1/(Currency::find($tc->BudgetCurrencyID)->CurrencyValue);
                $itemTechId = TechCostItemTechLink::where('TechCostId', $tc->TechCostId)->first()->ItemTechId;
                $brandName = DB::table('ItemTech as a1')
                                ->join('Brand as a2', 'a2.BrandId', 'a1.BrandId')
                                ->where('a1.ItemTechStatus', ACTIVE)
                                ->where('a1.ItemTechId', $itemTechId)
                                ->first()->BrandName;
                if ($tc->CostTypeId == CostType::OPENENDED) {
                    if ($tc->PaymentPeriodId == PaymentPeriod::ONCE) {
                        if ($tc->FirstPaymentDate && date_format(
                            date_create($tc->FirstPaymentDate),
                            'm-Y'
                        ) == $monthYear) {
                            if (!array_key_exists($brandName, $brandValue)) {
                                $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            } else {
                                $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            }
                        }
                    } elseif ($tc->PaymentPeriodId == PaymentPeriod::MONTHLY && $tc->FirstPaymentDate) {
                        $date = date_format(date_create($tc->FirstPaymentDate), 'm-Y');
                        $date = explode('-', $date);
                        $dateToTest = explode('-', $monthYear);
                        if (($dateToTest[0] >= $date[0] && $dateToTest[1] == $date[1]) || $dateToTest[1] > $date[1]) {
                            if (!array_key_exists($brandName, $brandValue)) {
                                $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            } else {
                                $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            }
                        }
                    } elseif ($tc->PaymentPeriodId == PaymentPeriod::QUATERLY && $tc->FirstPaymentDate) {
                        $mon = 0;
                        $month = array();
                        while($mon <= $this->totalMonths) {
                            array_push($month, explode('-', date('m-Y', strtotime(
                                "+".$mon." month",
                                strtotime($tc->FirstPaymentDate)
                            ))));
                            $mon += 3;
                        }

                        $dateToTest = explode('-', $monthYear);
                        foreach($month as $mon) {
                            if (($mon[0] == $dateToTest[0] && $mon[1] == $dateToTest[1])) {
                                if (!array_key_exists($brandName, $brandValue)) {
                                    $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                } else {
                                    $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                }
                            }
                        }
                    } elseif ($tc->PaymentPeriodId == PaymentPeriod::ANNUALLY && $tc->FirstPaymentDate) {
                        $mon = 0;
                        $month = array();
                        while($mon <= $this->totalMonths) {
                            array_push($month, explode('-', date('m-Y', strtotime(
                                "+".$mon." month",
                                strtotime($tc->FirstPaymentDate)
                            ))));
                            $mon += 12;
                        }
                        $dateToTest = explode('-', $monthYear);
                        foreach($month as $mon) {
                            if (($mon[0] == $dateToTest[0] && $mon[1] == $dateToTest[1])) {
                                if (!array_key_exists($brandName, $brandValue)) {
                                    $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                } else {
                                    $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                }
                            }
                        }
                    }
                } else {
                    if ($tc->FirstPaymentDate && !$tc->LastPaymentDate && date_format(date_create($tc->FirstPaymentDate), 'm-Y') == $monthYear) {
                        if (!array_key_exists($brandName, $brandValue)) {
                            $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                        } else {
                            $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                        }
                    } elseif ($tc->FirstPaymentDate && $tc->LastPaymentDate) {
                        if ($tc->PaymentPeriodId == PaymentPeriod::ONCE) {
                            if ($tc->FirstPaymentDate && date_format(
                                date_create($tc->FirstPaymentDate),
                                'm-Y'
                            ) == $monthYear) {
                                if (!array_key_exists($brandName, $brandValue)) {
                                    $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                } else {
                                    $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                }
                            }
                        } elseif ($tc->PaymentPeriodId == PaymentPeriod::MONTHLY) {
                            $fpDate = date('d-m-Y', strtotime($tc->FirstPaymentDate));
                            $fpDate = new DateTime($fpDate);
                            $lpDate = date('d-m-Y', strtotime($tc->LastPaymentDate));
                            $lpDate = new DateTime($lpDate);
                            $fpDateTest = new DateTime('31-'.$monthYear);
                            $lpDateTest = new DateTime('01-'.$monthYear);
                            if ($fpDate <= $fpDateTest && $lpDate >= $lpDateTest) {
                                if (!array_key_exists($brandName, $brandValue)) {
                                    $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                } else {
                                    $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                }
                            }
                        } elseif ($tc->PaymentPeriodId == PaymentPeriod::QUATERLY) {
                            $fpDate = new DateTime(date('d-m-Y', strtotime($tc->FirstPaymentDate)));
                            $mon = 0;
                            $month = array();
                            while($mon <= $this->totalMonths) {
                                array_push($month, explode('-', date('m-Y', strtotime(
                                    "+".$mon." month",
                                    strtotime($tc->FirstPaymentDate)
                                ))));
                                $mon += 3;
                            }
                            $lpDate = date('d-m-Y', strtotime($tc->LastPaymentDate));
                            $lpDate = new DateTime($lpDate);
                            $keyy = explode('-', $monthYear);
                            $fpDateTest = new DateTime('31-'.$monthYear);
                            $lpDateTest = new DateTime('01-'.$monthYear);
                            foreach($month as $mon) {
                                if ($fpDate <= $fpDateTest && $keyy[0] == $mon[0] && $lpDate >= $lpDateTest) {
                                    if (!array_key_exists($brandName, $brandValue)) {
                                        $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                            ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    } else {
                                        $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                            ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    }
                                }
                            }
                        } elseif ($tc->PaymentPeriodId == PaymentPeriod::ANNUALLY && $tc->FirstPaymentDate) {
                            $fpDate = new DateTime(date('d-m-Y', strtotime($tc->FirstPaymentDate)));
                            $mon = 0;
                            $month = array();
                            while($mon <= $this->totalMonths) {
                                array_push($month, explode('-', date('m-Y', strtotime(
                                    "+".$mon." month",
                                    strtotime($tc->FirstPaymentDate)
                                ))));
                                $mon += 12;
                            }
                            $lpDate = date('d-m-Y', strtotime($tc->LastPaymentDate));
                            $lpDate = new DateTime($lpDate);

                            $keyy = explode('-', $monthYear);
                            $fpDateTest = new DateTime('31-'.$monthYear);
                            $lpDateTest = new DateTime('01-'.$monthYear);
                            foreach($month as $mon) {
                                if ($fpDate <= $fpDateTest && $keyy[0] == $mon[0] && $lpDate >= $lpDateTest) {
                                    if (!array_key_exists($brandName, $brandValue)) {
                                        $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                            ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    } else {
                                        $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                            ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    }
                                }
                            }
                        }
                    }

                    if ($tc->RenewalDate && date_format(date_create($tc->RenewalDate), 'm-Y') == $monthYear) {
                        if (!array_key_exists($brandName, $brandValue)) {
                            $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                        } else {
                            $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                        }
                    }
                }
            }

            $res = array();
            foreach ($brandValue as $brand => $val) {
                $brandId = Brand::where('BrandName', $brand)->first()->BrandId;
                $companyId = CompanyBrand::where('BrandId', $brandId)->first()->CompanyId;
                $companyName = Company::find($companyId)->CompanyName;
                $data = ['x' => $companyName, 'value' => $val];
                array_push($res, $data);
            }
            usort($res, fn($a, $b) => $b['value'] <=> $a['value']);
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * forecast model spend
     */
    private function techForecastSpendModel($req, $clientId)
    {
        try {
            $companyId = Company::where('CompanyName', $req->CompanyName)->first()->CompanyId;
            $brandIds = CompanyBrand::where('CompanyId', $companyId)->pluck('BrandId')->toArray();

            $techCost = DB::table('TechCost as tc')
            ->join('TechCostItemTechLink as link', 'link.TechCostId', '=', 'tc.TechCostId')
            ->join('v_ItemTech as vit', 'vit.ItemTechId', '=', 'link.ItemTechId')
            ->where('vit.ClientId', $clientId)
            ->whereIn('vit.BrandId', $brandIds)
            ->where('vit.ItemTechStatus', ACTIVE)
            ->whereNotIn('vit.LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::CANCELLEDNAME])
            ->when(
                $req->CostType === 'AutoRenew',
                fn($q) => $q->where('tc.CostTypeId', CostType::OPENENDED)
            )
            ->when(
                $req->CostType === 'ManualRenew',
                fn($q) => $q->whereIn('tc.CostTypeId', [
                    CostType::PURCHASED,
                    CostType::RENTED,
                    CostType::FIXEDLENGTH,
                ])
            )
            ->select('tc.*')
            ->get();
            $monthYear = $req->MonthYear;

            $productValue = array();
            $productAssets = array();
            foreach ($techCost as $tc) {
                $currencyValue = 1/(Currency::find($tc->BudgetCurrencyID)->CurrencyValue);
                $itemTechId = TechCostItemTechLink::where('TechCostId', $tc->TechCostId)->first()->ItemTechId;
                $brandId = DB::table('v_ItemTech')->where('ItemTechStatus', ACTIVE)->where('ItemTechId', $itemTechId)->first()->BrandProductId;
                $product = BrandProductMaster::where('BrandProductId', $brandId)->first();
                $productId = $product->ProductDescription ? $product->ProductId.' - ('. $product->ProductDescription.')' : $product->ProductId;
                if ($tc->CostTypeId == CostType::OPENENDED) {
                    if ($tc->PaymentPeriodId == PaymentPeriod::ONCE) {
                        if ($tc->FirstPaymentDate && date_format(date_create(
                            $tc->FirstPaymentDate
                        ), 'm-Y') == $monthYear) {
                            if (!array_key_exists($productId, $productValue)) {
                                $productValue[$productId] = $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                $productAssets[$productId] = array($itemTechId);
                            } else {
                                $productValue[$productId] += $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                array_push($productAssets[$productId], $itemTechId);
                            }
                        }
                    } elseif ($tc->PaymentPeriodId == PaymentPeriod::MONTHLY && $tc->FirstPaymentDate) {
                        $date = date_format(date_create($tc->FirstPaymentDate), 'm-Y');
                        $date = explode('-', $date);
                        $dateToTest = explode('-', $monthYear);
                        if (($dateToTest[0] >= $date[0] && $dateToTest[1] == $date[1]) || $dateToTest[1] > $date[1]) {
                            if (!array_key_exists($productId, $productValue)) {
                                $productValue[$productId] = $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                $productAssets[$productId] = array($itemTechId);
                            } else {
                                $productValue[$productId] += $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                array_push($productAssets[$productId], $itemTechId);
                            }
                        }
                    } elseif ($tc->PaymentPeriodId == PaymentPeriod::QUATERLY && $tc->FirstPaymentDate) {
                        $mon = 0;
                        $month = array();
                        while($mon <= $this->totalMonths) {
                            array_push($month, explode('-', date('m-Y', strtotime(
                                "+".$mon." month",
                                strtotime($tc->FirstPaymentDate)
                            ))));
                            $mon += 3;
                        }

                        $dateToTest = explode('-', $monthYear);
                        foreach($month as $mon) {
                            if (($mon[0] == $dateToTest[0] && $mon[1] == $dateToTest[1])) {
                                if (!array_key_exists($productId, $productValue)) {
                                    $productValue[$productId] = $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    $productAssets[$productId] = array($itemTechId);
                                } else {
                                    $productValue[$productId] += $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    array_push($productAssets[$productId], $itemTechId);
                                }
                            }
                        }
                    } elseif ($tc->PaymentPeriodId == PaymentPeriod::ANNUALLY && $tc->FirstPaymentDate) {
                        $mon = 0;
                        $month = array();
                        while($mon <= $this->totalMonths) {
                            array_push($month, explode('-', date('m-Y', strtotime(
                                "+".$mon." month",
                                strtotime($tc->FirstPaymentDate)
                            ))));
                            $mon += 12;
                        }
                        $dateToTest = explode('-', $monthYear);
                        foreach($month as $mon) {
                            if ($mon[0] == $dateToTest[0] && $mon[1] == $dateToTest[1]) {
                                if (!array_key_exists($productId, $productValue)) {
                                    $productValue[$productId] = $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    $productAssets[$productId] = array($itemTechId);
                                } else {
                                    $productValue[$productId] += $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    array_push($productAssets[$productId], $itemTechId);
                                }
                            }
                        }
                    }
                } else {
                    if ($tc->FirstPaymentDate && date_format(date_create($tc->FirstPaymentDate), 'm-Y') == $monthYear) {
                        if (!array_key_exists($productId, $productValue)) {
                            $productValue[$productId] = $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            $productAssets[$productId] = array($itemTechId);
                        } else {
                            $productValue[$productId] += $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            array_push($productAssets[$productId], $itemTechId);
                        }
                    } elseif ($tc->FirstPaymentDate && $tc->LastPaymentDate) {
                        if ($tc->PaymentPeriodId == PaymentPeriod::ONCE) {
                            if ($tc->FirstPaymentDate &&
                                date_format(date_create($tc->FirstPaymentDate), 'm-Y') == $monthYear) {
                                if (!array_key_exists($productId, $productValue)) {
                                    $productValue[$productId] = $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    $productAssets[$productId] = array($itemTechId);
                                } else {
                                    $productValue[$productId] += $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    array_push($productAssets[$productId], $itemTechId);
                                }
                            }
                        } elseif ($tc->PaymentPeriodId == PaymentPeriod::MONTHLY) {
                            $fpDate = date('d-m-Y', strtotime($tc->FirstPaymentDate));
                            $fpDate = new DateTime($fpDate);
                            $lpDate = date('d-m-Y', strtotime($tc->LastPaymentDate));
                            $lpDate = new DateTime($lpDate);
                            $fpDateTest = new DateTime('31-'.$monthYear);
                            $lpDateTest = new DateTime('01-'.$monthYear);
                            if ($fpDate <= $fpDateTest && $lpDate >= $lpDateTest) {
                                if (!array_key_exists($productId, $productValue)) {
                                    $productValue[$productId] = $tc->BudgetPaymentValue ?
                                        ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                    $productAssets[$productId] = array($itemTechId);
                                } else {
                                    $productValue[$productId] += $tc->BudgetPaymentValue ? (
                                        $currencyValue*$tc->BudgetPaymentValue) : 0;
                                    array_push($productAssets[$productId], $itemTechId);
                                }
                            }
                        } elseif ($tc->PaymentPeriodId == PaymentPeriod::QUATERLY) {
                            $fpDate = new DateTime(date('d-m-Y', strtotime($tc->FirstPaymentDate)));
                            $mon = 0;
                            $month = array();
                            while($mon <= $this->totalMonths) {
                                array_push($month, explode('-', date('m-Y', strtotime(
                                    "+".$mon." month",
                                    strtotime($tc->FirstPaymentDate)
                                ))));
                                $mon += 3;
                            }
                            $lpDate = date('d-m-Y', strtotime($tc->LastPaymentDate));
                            $lpDate = new DateTime($lpDate);
                            $keyy = explode('-', $monthYear);
                            $fpDateTest = new DateTime('31-'.$monthYear);
                            $lpDateTest = new DateTime('01-'.$monthYear);
                            foreach($month as $mon) {
                                if ($fpDate <= $fpDateTest && $keyy[0] == $mon[0] && $lpDate >= $lpDateTest) {
                                    if (!array_key_exists($productId, $productValue)) {
                                        $productValue[$productId] = $tc->BudgetPaymentValue ?
                                            ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                        $productAssets[$productId] = array($itemTechId);
                                    } else {
                                        $productValue[$productId] += $tc->BudgetPaymentValue ?
                                            ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                        array_push($productAssets[$productId], $itemTechId);
                                    }
                                }
                            }
                        } elseif ($tc->PaymentPeriodId == PaymentPeriod::ANNUALLY && $tc->FirstPaymentDate) {
                            $fpDate = new DateTime(date('d-m-Y', strtotime($tc->FirstPaymentDate)));
                            $mon = 0;
                            $month = array();
                            while($mon <= $this->totalMonths) {
                                array_push($month, explode('-', date('m-Y', strtotime(
                                    "+".$mon." month",
                                    strtotime($tc->FirstPaymentDate)
                                ))));
                                $mon += 12;
                            }
                            $lpDate = date('d-m-Y', strtotime($tc->LastPaymentDate));
                            $lpDate = new DateTime($lpDate);

                            $keyy = explode('-', $monthYear);
                            $fpDateTest = new DateTime('31-'.$monthYear);
                            $lpDateTest = new DateTime('01-'.$monthYear);
                            foreach($month as $mon) {
                                if ($fpDate <= $fpDateTest && $keyy[0] == $mon[0] && $lpDate >= $lpDateTest) {
                                    if (!array_key_exists($productId, $productValue)) {
                                        $productValue[$productId] = $tc->BudgetPaymentValue ?
                                            ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                        $productAssets[$productId] = array($itemTechId);
                                    } else {
                                        $productValue[$productId] += $tc->BudgetPaymentValue ?
                                            ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                        array_push($productAssets[$productId], $itemTechId);
                                    }
                                }
                            }
                        }
                    }

                    if ($tc->RenewalDate && date_format(date_create($tc->RenewalDate), 'm-Y') == $monthYear) {
                        if (!array_key_exists($productId, $productValue)) {
                            $productValue[$productId] = $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            $productAssets[$productId] = array($itemTechId);
                        } else {
                            $productValue[$productId] += $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            array_push($productAssets[$productId], $itemTechId);
                        }
                    }
                }
            }

            $res = array();
            foreach ($productValue as $product => $val) {
                $data = ['x' => $product, 'value' => $val, 'ItemTechId' => $productAssets[$product]];
                array_push($res, $data);
            }
            usort($res, fn($a, $b) => $b['value'] <=> $a['value']);
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * auto renew forcast
     */
    private function techAutoRenewForecast($clientId)
    {
        try {
            $cacheKey = 'techAutoRenewForecastChart:' . $clientId;

            if (Redis::exists($cacheKey) && !$this->refresh) {
                return json_decode(Redis::get($cacheKey));
            }

            // Preload currency values
            $currencies = Currency::pluck('CurrencyValue', 'CurrencyId')->toArray();

            // Prepare monthYear buckets
            $monthYear = [];
            $i = 4;
            $base = strtotime(date('Y-m') . '-01 00:00:01');

            while ($i != -1) {
                $monthYear[date('m-Y', strtotime('-' . --$i . ' month', $base))] = array_fill(0, 8, 0);
            }

            $i = 1;
            while ($i != 61) {
                $monthYear[date('m-Y', strtotime('+' . $i++ . ' month', $base))] = array_fill(0, 8, 0);
            }

            // Stream through data in chunks
            DB::table('v_ItemTech as it')
                ->join('TechCostItemTechLink as link', 'it.ItemTechId', '=', 'link.ItemTechId')
                ->join('TechCost as tc', 'tc.TechCostId', '=', 'link.TechCostId')
                ->where('it.ClientId', $clientId)
                ->where('it.ItemTechStatus', ACTIVE)
                ->whereNotIn('it.LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::CANCELLEDNAME])
                ->where('tc.CostTypeId', CostType::OPENENDED)
                ->select('tc.*', 'it.TechType', 'link.ItemTechId')
                ->orderBy('tc.TechCostId')
                ->chunk(1000, function ($rows) use (&$monthYear, $currencies) {
                    foreach ($rows as $tc) {
                        $currencyValue = isset($currencies[$tc->BudgetCurrencyID]) && $currencies[$tc->BudgetCurrencyID] > 0
                            ? 1 / $currencies[$tc->BudgetCurrencyID]
                            : 1;

                        $techType = $tc->TechType;
                        $budget = $tc->BudgetPaymentValue ? $currencyValue * $tc->BudgetPaymentValue : 0;
                        $firstDate = $tc->FirstPaymentDate ? date_create($tc->FirstPaymentDate) : null;

                        if (!$firstDate) continue;

                        $firstMonth = date_format($firstDate, 'm-Y');

                        switch ($tc->PaymentPeriodId) {
                            case PaymentPeriod::ONCE:
                                if (array_key_exists($firstMonth, $monthYear)) {
                                    $monthYear[$firstMonth] = $this->addForecast($monthYear[$firstMonth], $techType, $budget);
                                }
                                break;

                            case PaymentPeriod::MONTHLY:
                                foreach ($monthYear as $key => $value) {
                                    if (strtotime($key) >= strtotime($firstMonth)) {
                                        $monthYear[$key] = $this->addForecast($value, $techType, $budget);
                                    }
                                }
                                break;

                            case PaymentPeriod::QUATERLY:
                                $mon = 0;
                                while ($mon <= $this->totalMonths) {
                                    $m = date('m-Y', strtotime("+" . $mon . " month", strtotime($tc->FirstPaymentDate)));
                                    if (isset($monthYear[$m])) {
                                        $monthYear[$m] = $this->addForecast($monthYear[$m], $techType, $budget);
                                    }
                                    $mon += 3;
                                }
                                break;

                            case PaymentPeriod::ANNUALLY:
                                $mon = 0;
                                while ($mon <= $this->totalMonths) {
                                    $m = date('m-Y', strtotime("+" . $mon . " month", strtotime($tc->FirstPaymentDate)));
                                    if (isset($monthYear[$m])) {
                                        $monthYear[$m] = $this->addForecast($monthYear[$m], $techType, $budget);
                                    }
                                    $mon += 12;
                                }
                                break;
                        }
                    }
                });

            // Final Forecast Calc
            $maximum = 0;
            foreach ($monthYear as $data) {
                $sum = array_sum(array_slice($data, 1));
                $maximum = max($maximum, $sum);
            }

            $res = [];
            foreach ($monthYear as $key => $monthData) {
                $sum = array_sum(array_slice($monthData, 1));
                $percent = $maximum > 0 ? round(($sum / $maximum) * 100, 2) : 0;
                array_unshift($monthData, $percent);
                array_unshift($monthData, $key);
                $res[] = $monthData;
            }

            Redis::set($cacheKey, json_encode([
                'Data' => $res,
                'TechTypes' => DB::table('TechTypes')->orderBy('TechTypesId')->pluck('TechType')->toArray()
            ]));

            return json_decode(Redis::get($cacheKey));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    private function addForecast(array $data, string $techType, float $value): array
    {
        return match ($techType) {
            'Hardware' => $this->setTypeValue($data, 1, $value),
            'License' => $this->setTypeValue($data, 2, $value),
            'Subscription' => $this->setTypeValue($data, 3, $value),
            'Maintenance' => $this->setTypeValue($data, 4, $value),
            'Virtual Machines' => $this->setTypeValue($data, 5, $value),
            'Freeware' => $this->setTypeValue($data, 6, $value),
            'Certificate' => $this->setTypeValue($data, 7, $value),
            default => $data
        };
    }

    private function setTypeValue(array $data, int $index, float $value): array
    {
        $data[$index] += $value;
        return $data;
    }

    private function techAutoRenewForecastManufacturer($req, $clientId)
    {
        try {
            $techCost = DB::table('TechCost as tc')
            ->join('TechCostItemTechLink as link', 'link.TechCostId', '=', 'tc.TechCostId')
            ->join('v_ItemTech as vit', 'vit.ItemTechId', '=', 'link.ItemTechId')
            ->where([
                ['vit.ClientId', '=', $clientId],
                ['vit.TechType', '=', $req->TechType],
                ['vit.ItemTechStatus', '=', ACTIVE],
            ])
            ->whereNotIn('vit.LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::CANCELLEDNAME])
            ->where('tc.CostTypeId', CostType::OPENENDED)
            ->select('tc.*')
            ->get();

            $monthYear = $req->MonthYear;
            $brandValue = array();
            foreach ($techCost as $tc) {
                $currencyValue = 1/(Currency::find($tc->BudgetCurrencyID)->CurrencyValue);
                $itemTechId = TechCostItemTechLink::where('TechCostId', $tc->TechCostId)->first()->ItemTechId;
                $brandName = DB::table('v_ItemTech')->where('ItemTechStatus', ACTIVE)->where('ItemTechId', $itemTechId)->first()->BrandName;
                if ($tc->PaymentPeriodId == PaymentPeriod::ONCE) {
                    if ($tc->FirstPaymentDate &&
                        date_format(date_create($tc->FirstPaymentDate), 'm-Y') == $monthYear) {
                        if (!array_key_exists($brandName, $brandValue)) {
                            $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                        } else {
                            $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                        }
                    }
                } elseif ($tc->PaymentPeriodId == PaymentPeriod::MONTHLY && $tc->FirstPaymentDate) {
                    $date = date_format(date_create($tc->FirstPaymentDate), 'm-Y');
                    $date = explode('-', $date);
                    $dateToTest = explode('-', $monthYear);
                    if (($dateToTest[0] >= $date[0] && $dateToTest[1] == $date[1]) || $dateToTest[1] > $date[1]) {
                        if (!array_key_exists($brandName, $brandValue)) {
                            $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                        } else {
                            $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                        }
                    }
                } elseif ($tc->PaymentPeriodId == PaymentPeriod::QUATERLY && $tc->FirstPaymentDate) {
                    $mon = 0;
                    $month = array();
                    while($mon <= $this->totalMonths) {
                        array_push($month, explode('-', date('m-Y', strtotime(
                            "+".$mon." month",
                            strtotime($tc->FirstPaymentDate)
                        ))));
                        $mon += 3;
                    }

                    $dateToTest = explode('-', $monthYear);
                    foreach($month as $mon) {
                        if ($mon[0] == $dateToTest[0] && $mon[1] == $dateToTest[1]) {
                            if (!array_key_exists($brandName, $brandValue)) {
                                $brandValue[$brandName] = $tc->BudgetPaymentValue ? ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            } else {
                                $brandValue[$brandName] += $tc->BudgetPaymentValue ? ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            }
                        }
                    }
                } elseif ($tc->PaymentPeriodId == PaymentPeriod::ANNUALLY && $tc->FirstPaymentDate) {
                    $mon = 0;
                    $month = array();
                    while($mon <= $this->totalMonths) {
                        array_push($month, explode('-', date('m-Y', strtotime(
                            "+".$mon." month",
                            strtotime($tc->FirstPaymentDate)
                        ))));
                        $mon += 12;
                    }
                    $dateToTest = explode('-', $monthYear);
                    foreach($month as $mon) {
                        if ($mon[0] == $dateToTest[0] && $mon[1] == $dateToTest[1]) {
                            if (!array_key_exists($brandName, $brandValue)) {
                                $brandValue[$brandName] = $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            } else {
                                $brandValue[$brandName] += $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            }
                        }
                    }
                }
            }

            $res = array();
            foreach ($brandValue as $brand => $val) {
                $brandId = Brand::where('BrandName', $brand)->first()->BrandId;
                $companyId = CompanyBrand::where('BrandId', $brandId)->first()->CompanyId;
                $companyName = Company::find($companyId)->CompanyName;
                $data = ['x' => $companyName, 'value' => $val];
                array_push($res, $data);
            }
            usort($res, fn($a, $b) => $b['value'] <=> $a['value']);
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * auto renew forecast model
     */
    private function techAutoRenewForecastModel($req, $clientId)
    {
        try {

            $companyId = Company::where('CompanyName', $req->CompanyName)->first()->CompanyId;
            $brandIds = CompanyBrand::where('CompanyId', $companyId)->pluck('BrandId')->toArray();
            $techCost = DB::table('TechCost as tc')
                ->join('TechCostItemTechLink as link', 'link.TechCostId', '=', 'tc.TechCostId')
                ->join('v_ItemTech as vit', 'vit.ItemTechId', '=', 'link.ItemTechId')
                ->where('vit.ClientId', $clientId)
                ->where('vit.ItemTechStatus', ACTIVE)
                ->whereIn('vit.BrandId', $brandIds)
                ->whereNotIn('vit.LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::CANCELLEDNAME])
                ->where('tc.CostTypeId', CostType::OPENENDED)
                ->select('tc.*')
                ->get();
            $monthYear = $req->MonthYear;
            $productValue = array();
            $productAssets = array();
            foreach ($techCost as $tc) {
                $currencyValue = 1/(Currency::find($tc->BudgetCurrencyID)->CurrencyValue);
                $itemTechId = TechCostItemTechLink::where('TechCostId', $tc->TechCostId)->first()->ItemTechId;
                $brandId = DB::table('v_ItemTech')->where('ItemTechStatus', ACTIVE)->where('ItemTechId', $itemTechId)->first()->BrandProductId;
                $product = BrandProductMaster::where('BrandProductId', $brandId)->first();
                $productId = $product->ProductDescription ? $product->ProductId.' - ('. $product->ProductDescription.')' : $product->ProductId;
                if ($tc->PaymentPeriodId == PaymentPeriod::ONCE) {
                    if ($tc->FirstPaymentDate && date_format(date_create($tc->FirstPaymentDate), 'm-Y') == $monthYear) {
                        if (!array_key_exists($productId, $productValue)) {
                            $productValue[$productId] = $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            $productAssets[$productId] = array($itemTechId);
                        } else {
                            $productValue[$productId] += $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            array_push($productAssets[$productId], $itemTechId);
                        }
                    }
                } elseif ($tc->PaymentPeriodId == PaymentPeriod::MONTHLY && $tc->FirstPaymentDate) {
                    $date = date_format(date_create($tc->FirstPaymentDate), 'm-Y');
                    $date = explode('-', $date);
                    $dateToTest = explode('-', $monthYear);
                    if (($dateToTest[0] >= $date[0] && $dateToTest[1] == $date[1]) || $dateToTest[1] > $date[1]) {
                        if (!array_key_exists($productId, $productValue)) {
                            $productValue[$productId] = $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            $productAssets[$productId] = array($itemTechId);
                        } else {
                            $productValue[$productId] += $tc->BudgetPaymentValue ?
                                ($currencyValue*$tc->BudgetPaymentValue) : 0;
                            array_push($productAssets[$productId], $itemTechId);
                        }
                    }
                } elseif ($tc->PaymentPeriodId == PaymentPeriod::QUATERLY && $tc->FirstPaymentDate) {
                    $mon = 0;
                    $month = array();
                    while($mon <= $this->totalMonths) {
                        array_push($month, explode('-', date('m-Y', strtotime(
                            "+".$mon." month",
                            strtotime($tc->FirstPaymentDate)
                        ))));
                        $mon += 3;
                    }

                    $dateToTest = explode('-', $monthYear);
                    foreach($month as $mon) {
                        if ($mon[0] == $dateToTest[0] && $mon[1] == $dateToTest[1]) {
                            if (!array_key_exists($productId, $productValue)) {
                                $productValue[$productId] = $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                $productAssets[$productId] = array($itemTechId);
                            } else {
                                $productValue[$productId] += $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                array_push($productAssets[$productId], $itemTechId);
                            }
                        }
                    }
                } elseif ($tc->PaymentPeriodId == PaymentPeriod::ANNUALLY && $tc->FirstPaymentDate) {
                    $mon = 0;
                    $month = array();
                    while($mon <= $this->totalMonths) {
                        array_push($month, explode('-', date('m-Y', strtotime(
                            "+".$mon." month",
                            strtotime($tc->FirstPaymentDate)
                        ))));
                        $mon += 12;
                    }
                    $dateToTest = explode('-', $monthYear);
                    foreach($month as $mon) {
                        if ($mon[0] == $dateToTest[0] && $mon[1] == $dateToTest[1]) {
                            if (!array_key_exists($productId, $productValue)) {
                                $productValue[$productId] = $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                $productAssets[$productId] = array($itemTechId);
                            } else {
                                $productValue[$productId] += $tc->BudgetPaymentValue ?
                                    ($currencyValue*$tc->BudgetPaymentValue) : 0;
                                array_push($productAssets[$productId], $itemTechId);
                            }
                        }
                    }
                }
            }

            $res = array();
            foreach ($productValue as $product => $val) {
                $data = ['x' => $product, 'value' => $val, 'ItemTechId' => $productAssets[$product]];
                array_push($res, $data);
            }
            usort($res, fn($a, $b) => $b['value'] <=> $a['value']);
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
