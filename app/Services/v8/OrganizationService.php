<?php

namespace App\Services\v8;

use App\Events\v8\ProductDataQueuedEvent;
use App\Jobs\v8\UpdateUserRedis;
use App\Models\Address\AddressBook;
use App\Models\Clients\Client;
use App\Models\Clients\ClientDeptLink;
use App\Models\Clients\ClientDefaultRenewalYear;
use App\Models\User\UserClientLink;
use App\Models\Department;
use App\Models\DepartmentHierarchy;
use Illuminate\Support\Facades\DB;
use App\Models\Alerts\Alert;
use App\Models\ClientDefaultBehaviour;
use App\Models\Company\CompanyIndustry;
use App\Models\Industry;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\Technology\TechCost;
use App\Models\User\User;
use App\Models\User\UserRole;
use Carbon\Carbon;
use Exception;
use stdClass;
use Illuminate\Support\Facades\Auth;
use App\Services\Traits\v8\DepartmentTrait;
use Illuminate\Pagination\Paginator;

/** php:S112 is Used to ignore the throw Generic exception sonar error
 * @SuppressWarnings("php:S112","php:S1448")
 */
class OrganizationService
{
    use DepartmentTrait;

    protected $authenticateUser;
    protected $authenticateUserId;
    protected $authenticateClientId;
    protected $response = [];

    public function __construct()
    {
        $this->authenticateUser = Auth::user();
        // Check if the user is authenticated and has a userClientLink
        if ($this->authenticateUser && $this->authenticateUser->userClientLink) {
            $this->authenticateUserId = $this->authenticateUser->UserId;
            $this->authenticateClientId = $this->authenticateUser->userClientLink->ClientId;
        } else {
            $this->authenticateUserId = null;
            $this->authenticateClientId = null;
        }
    }

    public function getAuthenticateUser()
    {
        return $this->authenticateUser;
    }

    public function getAuthenticateUserId()
    {
        return $this->authenticateUserId;
    }

    public function getAuthenticateClientId()
    {
        return $this->authenticateClientId;
    }


    public function getAction($request, $action, $isBulkImport = null)
    {
        switch ($action) {
            case "saveAssetConfig":
                $this->response = $this->saveAssetConfig($request);
                break;
            case "getAssetConfig":
                $this->response = $this->getAssetConfig($request);
                break;
            case "addDepartment":
                $this->response = $this->addDepartment($request, $isBulkImport);
                break;
            case "getPreSetAndCustomDepartmentsList":
                $this->response = $this->getPreSetAndCustomDepartmentsList($request);
                break;
            case "editDepartment":
                $this->response = $this->editDepartment($request, $isBulkImport);
                break;
            case "getDepartmetById":
                $this->response = $this->getDepartmetById($request);
                break;
            case "listingDepartments":
                $this->response = $this->listingDepartments($request);
                break;
            case "getdaysDropdown":
                $this->response = $this->getdaysDropdown($request);
                break;
            case "notificationDays":
                $this->response = $this->notificationDays($request);
                break;
            case "updateNotificationDays":
                $this->response = $this->updateNotificationDays($request);
                break;
            case 'deleteDepartment':
                $this->response = $this->deleteDepartment($request);
                break;
            case 'hardwareRenewalYears':
                $this->response = $this->hardwareRenewalYears($request);
                break;
            case 'storeCompanyInfo':
                $this->response = $this->storeCompanyInfo($request);
                break;
            case 'getCompanyInfo':
                $this->response = $this->getCompanyInfo($request);
                break;
            case 'getIndustry':
                $this->response = $this->getIndustry($request);
                break;
            case 'validateDepartmentBulkData':
                $this->response = $this->validateDepartmentBulkData($request);
                break;
            case 'getCostCenterList';
                $this->response = $this->getCostCenterList($request);
                break;
            case "saveDefaultBehaviours":
                $this->response = $this->saveDefaultBehaviours($request);
                break;
            case "getDefaultBehaviours":
                $this->response = $this->getDefaultBehaviours($request);
                break;
            default:
                $this->response = "Invalid method name";
                break;
        }
        return $this->response;
    }

    // Organization asset config (upper section) save api
    private function saveAssetConfig($request)
    {
        $assetConfigValue = $request->get('assetld_config');
        $employeeConfigValue = $request->get('employee_config');
        $locationConfigValue = $request->get('location_config');

        // get client id
        $userClient = UserClientLink::where('UserId', $this->authenticateUserId)->get();
        $clientId = $userClient[0]->ClientId;

        Client::where('ClientId', $clientId)
            ->update([
                'AssetIdConfig' => $assetConfigValue,
                'EmployeeIdConfig' => $employeeConfigValue,
                'LocationIdConfig' => $locationConfigValue
            ]);

        Alert::where('ClientId', $clientId)
            ->whereIn('AlertSourceTypeId', [16])
            ->update([
                'Status' => 'Deleted',
                'IsRead' => 1
            ]);

        UpdateUserRedis::dispatch($this->authenticateUserId);

        // update locationreference as clientid+addressbookid if locationid is system generated
        if ($locationConfigValue) {
            $addressBookId = $this->authenticateUser->userClientLink
                ->userClient->companyClientLink->company->AddressId;

            AddressBook::where('AddressBookId', $addressBookId)
                ->update(['LocationReference' => $clientId . "" . $addressBookId]);
        }

        return true;
    }
    // Organization asset config get api
    private function getAssetConfig()
    {
        $userClient = UserClientLink::where('UserId', $this->authenticateUserId)->get();
        $clientId = $userClient[0]->ClientId;

        // get asset employee location checkbox values
        return Client::where('ClientId', $clientId)
            ->get();
    }


    // Add custom department
    private function addDepartment($request, $isBulkImport)
    {
        try {
            $user = $this->authenticateUser;
            $languageId = empty($user->LanguageId) ? null : $user->LanguageId;
            $clientId = $request->clientId;
            $departmentName = $request->department_name;

            if ($request->status == 'Active' || $request->status == 'Inactive') {
                $request->status = $request->status == 'Active' ? '1' : '0';
            }

            // department with same name can exist in department table with different client id
            $data = Department::where(['DepartmentName' => $departmentName])->get();

            if ($this->isDepartmentExistWithAdmin($data)) {
                return $this->handleAdminDepartment(
                    $data,
                    $clientId,
                    $request,
                    $isBulkImport,
                    $languageId,
                    $request->status
                );
            } else {
                return $this->handleClientDepartment(
                    $data,
                    $clientId,
                    $request,
                    $isBulkImport,
                    $languageId,
                    $request->status
                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    public function createOrUpdateDepartmentHierarchy($departmentId, $request, $user)
    {
        try {
            $existingChildHierarchies = $this->getExistingChildHierarchies($departmentId, $request->clientId);
            // Step 2: Process parent relationships
            $this->processParentRelationships($request, $departmentId, $user->UserId);
            // Step 3: Process child relationships
            $this->processChildRelationships($departmentId, $request, $user, $existingChildHierarchies);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    // Get pre set and custom added department list
    private function getPreSetAndCustomDepartmentsList()
    {
        try {
            $userClient = UserClientLink::where('UserId', $this->authenticateUserId)->get();
            $clientId = $userClient[0]->ClientId;

            $preSetDepartmentList = Department::where('ClientId', UserRole::ADMIN)->get();

            // Fetch department IDs created by members with the same client ID
            $departmentCreatedByMembers = ClientDeptLink::where('ClientId', $clientId)
                ->pluck('DepartmentId')
                ->all();

            // Find IDs in the department table
            $deptList = Department::whereIn('DepartmentId', $departmentCreatedByMembers)
                ->where('DepartmentStatus', Department::ACTIVE)
                ->get();

            return $preSetDepartmentList
                ->push(...$deptList)
                ->unique('DepartmentName')
                ->values()
                ->all();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    // Edit department
    private function editDepartment($request, $isBulkImport)
    {
        try {
            $user = $this->authenticateUser;
            DB::beginTransaction();
            $getDeptClientId = Department::where('DepartmentId', $request->departmentId)->first();
            if ($getDeptClientId->ClientId === UserRole::ADMIN) {
                // Create new department
                if (
                    $request->department_name !== $getDeptClientId->DepartmentName ||
                    $request->status !== $getDeptClientId->DepartmentStatus
                ) {
                    $addDepartment = Department::create([
                        'DepartmentName' => $request->department_name,
                        'LanguageId' => $getDeptClientId->LanguageId,
                        'ClientId' => $request->clientId,
                        'DepartmentStatus' => $request->status
                    ]);
                }
                // Add departmentId in ClientDeptLink table
                ClientDeptLink::updateOrCreate(
                    [
                        'DepartmentId' => $getDeptClientId->DepartmentId,
                        'ClientId' => $request->clientId,
                    ],
                    [
                        'DepartmentId' => isset($addDepartment) ?
                            $addDepartment->DepartmentId : $getDeptClientId->DepartmentId,
                        'CostCenter' => $request->costCenter
                    ]
                );
                $departmentId = isset($addDepartment) ?
                    $addDepartment->DepartmentId : $getDeptClientId->DepartmentId;
                DepartmentHierarchy::where(['ClientId' => $request->clientId, 'DepartmentChildId' => $request->departmentId])
                    ->update([
                        'DepartmentChildId' => $departmentId,
                        'Status' => ItemTech::DELETED,
                        'UpdatedBy' => $user->UserId
                    ]);
                DepartmentHierarchy::where(['ClientId' => $request->clientId, 'DepartmentParentId' => $request->departmentId])
                    ->update([
                        'DepartmentParentId' => $departmentId,
                        'Status' => ItemTech::DELETED,
                        'UpdatedBy' => $user->UserId
                    ]);
                $this->createOrUpdateDepartmentHierarchy($departmentId, $request, $user);
            }

            if ($getDeptClientId->ClientId !== UserRole::ADMIN) {
                $this->updateNonAdminDepartment($request, $isBulkImport, $user);
            }

            /**
             * Update Redis only if requested for a single update, not for bulk updates.
             * For bulk updates, this same function is called within the parent function.
             */
            if (!$isBulkImport) {
                updateUserRedis($this->authenticateUserId);
            }

            DB::commit();
            return true;
        } catch (Exception $e) {
            if (isset($isBulkImport) && $isBulkImport != null) {
                return ['errors' => $e->getMessage()];
            }
            throw new Exception($e->getMessage());
        }
    }

    //get department by id
    private function getDepartmetById($request)
    {
        try {
            return  Department::where('DepartmentId', $request->departmentId)->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    // Custom departmets listing, search, filtering
    public function listingDepartments($request, $param = null)
    {
        try {
            // Getting sorting column and value:-
            $sort = getSorting($request->Sort, 'Department.DepartmentName', 'desc');
            // fetch partner department to invite partner contact
            if (isset($request->PartnerClientId) && $request->PartnerClientId) {
                $client_id = $request->PartnerClientId;
            } else {
                $userClient = UserClientLink::where('UserId', $this->authenticateUserId)->get();
                $client_id = $userClient[0]->ClientId; //clientId
            }
            $excludeDepartments = [];
            $childDepartments = [];

            //fetch only hierarchy departments
            if (isset($request->DepartmentName) && $request->DepartmentName && !$request->noChildren) {
                $childDepartments = $this->getChildDepartmentIds($request->DepartmentName, $client_id);
            }

            //excliude departments for child dropdown if parent department is already in the hierarchy
            if (isset($request->DepartmentName) && $request->DepartmentName && $request->noChildren) {
                $excludeDepartments = $this->getParentDepartmentIds($request->DepartmentName, $client_id);
            }

            //  List of all Departments:-
            if ($param == 'department-wizards') {
                return Department::query();
            }

            // roles variable will fetch admin and user created departments
            // but if PartnerClientId is requested
            //then it is sure we need to fetch only departments which are created by partner
            // as this is partner contact invitation
            if (isset($request->PartnerClientId) && $request->PartnerClientId) {
                $roles = [$request->PartnerClientId];
            } else {
                $roles = $request->ClientId ? [$request->ClientId] : [$client_id, UserRole::ADMIN];
            }

            $excludeParentDepartments = [];
            if ($request->noChildren) {
                $excludeParentDepartments = $this->checkDepartmentsRecursive($client_id, $request);
            }

            // Departments Filters:-
            return Department::with([
                'parentDepartments' => function ($query) use ($client_id) {
                    $query->select('DepartmentParentId', 'DepartmentChildId', 'DepartmentName')
                        ->join('Department', 'Department.DepartmentId', '=', 'DepartmentParentId')
                        ->where('DepartmentHierarchy.ClientId', $client_id);
                },
                'childDepartments' => function ($query) use ($client_id) {
                    $query->select('DepartmentChildId', 'DepartmentParentId', 'DepartmentName')
                        ->join('Department', 'Department.DepartmentId', '=', 'DepartmentChildId')
                        ->where('DepartmentHierarchy.ClientId', $client_id);
                }
            ])
                ->when((count($childDepartments) > 0), function ($q) use ($childDepartments) {
                    $q->whereIn('Department.DepartmentId', $childDepartments);
                })
                ->when((count($excludeDepartments) > 0), function ($q) use ($excludeDepartments) {
                    $q->whereNotIn('Department.DepartmentId', $excludeDepartments);
                })
                ->where(fn($q) => $q->whereIn('Department.ClientId', $roles)
                    ->orWhere('cd.ClientId', $client_id))
                ->leftjoin(CLIENTDEPTLINK_ALIAS, function ($join) use ($client_id) {
                    $join->on('Department.DepartmentId', '=', 'cd.DepartmentId')
                        ->where('cd.ClientId', '=', $client_id);
                })
                ->when($request->filled('searchTerm'), function ($q) use ($request) {
                    $q->where('Department.DepartmentName', 'LIKE', "%{$request->searchTerm}%");
                })
                ->when((count($request->status) > 0), function ($q) use ($request) {
                    $q->whereIn('Department.DepartmentStatus', $request->status);
                })
                ->selectRaw('
                                MIN(Department.DepartmentId) as DepartmentId,
                                MIN(Department.ClientId) as ClientId,
                                Department.DepartmentName,
                                MIN(Department.DepartmentStatus) as DepartmentStatus,
                                MIN(Department.LanguageId) as LanguageId,
                                MIN(cd.CostCenter) as CostCenter
                            ')
                ->when(
                    !$request->ClientId,
                    function ($q) {
                        $q->where(function ($q) {
                            $q->whereNull('cd.DeletedAt')
                                ->whereNull('Department.DeletedAt');
                        })->orWhere(function ($q) {
                            $q->whereNotNull('cd.DeletedAt')
                                ->whereNull('Department.DeletedAt');
                        });
                    }
                )
                ->when(
                    $request->ClientId,
                    function ($q) {
                        $q->where(function ($q) {
                            $q->whereNull('cd.DeletedAt')
                                ->whereNull('Department.DeletedAt');
                        });
                    }
                )
                ->when(
                    $request->listAllDepartments,
                    function ($q) {
                        $q->where('Department.DepartmentStatus', Department::ACTIVE);
                    }
                )
                ->when(
                    $request->noChildren,  // Check if we need only top-level departments
                    function ($q) use ($excludeParentDepartments) {
                        $q->whereNotIn('Department.DepartmentId', $excludeParentDepartments);
                    }
                )
                ->groupByRaw('3')
                ->orderBy($sort['Column'], $sort['Value'])
                ->when($request->PerPage === INFINITE, fn($q) => $q->get(), fn($q) => $q->paginate($request->PerPage));
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }


    public function getDepartmentsDropdown($request)
    {
        try {
            $clientId = $this->getClientId($request);
            $excludeDepartments = $this->getExcludedDepartments($request, $clientId);
            $roles = $this->getRoles($request, $clientId);
            $excludeParentDepartments = $this->getExcludedParentDepartments($request, $clientId);

            $departments = $this->buildDepartmentsQuery(
                $request,
                $roles,
                $clientId,
                $excludeDepartments,
                $excludeParentDepartments
            );

            if ($request->has('Paginate') && json_decode($request->Paginate)) {
                return $this->paginateDepartments(
                    $request,
                    $departments,
                    $roles,
                    $clientId
                );
            }

            return $departments->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function getClientId($request)
    {
        try {
            if (isset($request->PartnerClientId) && $request->PartnerClientId) {
                return $request->PartnerClientId;
            }

            $userClient = UserClientLink::where('UserId', $this->authenticateUserId)->first();
            return $userClient->ClientId;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function getRoles($request, $client_id)
    {
        try {
            if (isset($request->PartnerClientId) && $request->PartnerClientId) {
                return [$request->PartnerClientId];
            }

            return $request->ClientId ? [$request->ClientId] : [$client_id, UserRole::ADMIN];
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function getExcludedDepartments($request, $client_id)
    {
        try {
            if (
                isset($request->DepartmentName) &&
                $request->DepartmentName &&
                $request->noChildren
            ) {
                return $this->getParentDepartmentIds(
                    $request->DepartmentName,
                    $client_id
                );
            }

            return [];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    private function getExcludedParentDepartments($request, $clientId)
    {
        try {
            if ($request->noChildren) {
                return $this->checkDepartmentsRecursive(
                    $clientId,
                    $request
                );
            }

            return [];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    private function buildDepartmentsQuery(
        $request,
        $roles,
        $clientId,
        $excludeDepartments,
        $excludeParentDepartments
    ) {
        try {
            return Department::when(count($excludeDepartments) > 0, function ($q) use ($excludeDepartments) {
                $q->whereNotIn('Department.DepartmentId', $excludeDepartments);
            })
                ->where(fn($q) => $q->whereIn('Department.ClientId', $roles)
                    ->orWhere('cd.ClientId', $clientId))
                ->leftJoin('ClientDeptLink as cd', function ($join) use ($clientId) {
                    $join->on('Department.DepartmentId', '=', 'cd.DepartmentId')
                        ->where('cd.ClientId', '=', $clientId);
                })
                ->when($request->filled('SearchInput'), function ($q) use ($request) {
                    $q->where('Department.DepartmentName', 'LIKE', "%{$request->SearchInput}%");
                })
                ->when(count($request->status) > 0, function ($q) use ($request) {
                    $q->whereIn('Department.DepartmentStatus', $request->status);
                })
                ->selectRaw('
                    MIN(Department.DepartmentId) as DepartmentId,
                    MIN(Department.ClientId) as ClientId,
                    Department.DepartmentName,
                    MIN(Department.DepartmentStatus) as DepartmentStatus,
                    MIN(Department.LanguageId) as LanguageId,
                    MIN(cd.CostCenter) as CostCenter
                ')
                ->when(!$request->ClientId, function ($q) {
                    $q->where(fn($q) => $q->whereNull('cd.DeletedAt')->whereNull('Department.DeletedAt'))
                        ->orWhere(fn($q) => $q->whereNotNull('cd.DeletedAt')->whereNull('Department.DeletedAt'));
                })
                ->when($request->ClientId, function ($q) {
                    $q->where(fn($q) => $q->whereNull('cd.DeletedAt')->whereNull('Department.DeletedAt'));
                })
                ->where('Department.DepartmentStatus', Department::ACTIVE)
                ->when($request->noChildren, function ($q) use ($excludeParentDepartments) {
                    $q->whereNotIn('Department.DepartmentId', $excludeParentDepartments);
                })
                ->groupByRaw('3')
                ->orderBy('Department.DepartmentName', 'ASC');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function paginateDepartments($request, $departments, $roles, $client_id)
    {
        try {
            $paginationCount = $request->PerPage
                ? $request->PerPage
                : DROPDOWN_PAGE_COUNT;

            $page = $request->Page ? $request->Page : 1;
            $offset = ($page - 1) * $paginationCount;

            $departments = $departments
                ->skip($offset)
                ->take($paginationCount)
                ->get();

            $selectedId = $request->has('SelectedId') ? $request->SelectedId : null;

            if (
                $page == 1 && $selectedId &&
                !in_array($selectedId, $departments->pluck('DepartmentId')->toArray())
            ) {
                $selectedDepartment = $this->getSelectedDepartment(
                    $selectedId,
                    $roles,
                    $client_id,
                    $request
                );

                if ($selectedDepartment) {
                    $departments->prepend($selectedDepartment);
                }
            }

            return $departments;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    private function getSelectedDepartment($selectedId, $roles, $client_id, $request)
    {
        try {
            return Department::where('cd.DepartmentId', $selectedId)
                ->leftJoin('ClientDeptLink as cd', function ($join) use ($client_id) {
                    $join->on('Department.DepartmentId', '=', 'cd.DepartmentId')
                        ->where('cd.ClientId', '=', $client_id);
                })
                ->where(fn($q) => $q->whereIn('Department.ClientId', $roles)
                    ->orWhere('cd.ClientId', $client_id))
                ->when($request->filled('SearchInput'), function ($q) use ($request) {
                    $q->where('DepartmentName', 'LIKE', "%{$request->SearchInput}%");
                })
                ->where('DepartmentStatus', Department::ACTIVE)
                ->selectRaw('
                    Department.DepartmentId as DepartmentId,
                    Department.ClientId as ClientId,
                    Department.DepartmentName,
                    Department.DepartmentStatus as DepartmentStatus,
                    Department.LanguageId as LanguageId,
                    cd.CostCenter as CostCenter
                ')
                ->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function checkDepartmentsRecursive($client_id, $request)
    {
        try {
            $excludeDepartments = DB::table('DepartmentHierarchy')
                ->select('DepartmentChildId')
                ->whereNotNull('DepartmentParentId')
                ->where('ClientId', $client_id)
                ->where('Status', '<>', ItemTech::DELETED)
                ->pluck('DepartmentChildId');

            $department = DB::table('Department')
                ->where('DepartmentName', $request->DepartmentName)
                ->first();

            $parents = [];
            if ($department) {
                $departmentId = $department->DepartmentId;

                $parent = DB::table('DepartmentHierarchy')
                    ->where('DepartmentChildId', $departmentId)
                    ->first();

                while ($parent) {
                    if (!$parent->DepartmentParentId) {
                        break;
                    }
                    array_push($parents, $parent->DepartmentParentId);
                    $parent = DB::table('DepartmentHierarchy')
                        ->where('DepartmentChildId', $parent->DepartmentParentId)
                        ->first();
                }
            }

            return $excludeDepartments->merge($parents);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function getdaysDropdown()
    {
        try {
            return  DB::table('NotificationMetadata')->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function notificationDays()
    {
        try {
            $userClient = UserClientLink::where('UserId', $this->authenticateUserId)->get();

            return Client::where('ClientId', '<>', null)
                ->where('ClientId', $userClient[0]->ClientId)
                ->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function updateNotificationDays($request)
    {
        try {
            return Client::where('ClientId', $request->ClientId)->update(array(
                'DbNotificationDays' => $request->notificationDaysId
            ));
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function deleteDepartment($id)
    {
        DB::beginTransaction();
        try {
            $authUser = auth('api')->user();
            $clientId = $authUser->userClientLink->ClientId;

            if ($clientId !== UserRole::ADMIN) {
                $clientDeptLink = ClientDeptLink::where(
                    [
                        'ClientId' => $clientId,
                        'DepartmentId' => $id
                    ]
                )->withTrashed()->first();

                $user = User::where('ClientDeptLinkId', $clientDeptLink->ClientDeptLinkId)
                    ->where('UserStatus', '<>', User::DELETED)->first();
            } else {
                $clientDeptLink = ClientDeptLink::where(
                    [
                        'DepartmentId' => $id
                    ]
                )->withTrashed()->pluck('ClientDeptLinkId')->toArray();

                if ($clientDeptLink) {
                    $user = User::whereIn('ClientDeptLinkId', $clientDeptLink)
                        ->where('UserStatus', '<>', User::DELETED)->first();
                } else {
                    $user = null;
                }
            }

            $itemTech = ItemTech::where(['ClientId' => $clientId, 'DepartmentId' => $id])->first();

            if ($itemTech || $user) {
                DB::rollBack();
                return User::CAN_NOT_DELETED;
            }

            if ($clientId !== UserRole::ADMIN) {
                ClientDeptLink::where('ClientDeptLinkId', $clientDeptLink->ClientDeptLinkId)->delete();
                DepartmentHierarchy::where(['ClientId' => $clientId, 'DepartmentChildId' => $id])
                    ->update([
                        'Status' => ItemTech::DELETED,
                        'UpdatedBy' => $authUser->UserId
                    ]);
                DepartmentHierarchy::where(['ClientId' => $clientId, 'DepartmentParentId' => $id])
                    ->update([
                        'DepartmentParentId' => null,
                        'UpdatedBy' => $authUser->UserId
                    ]);
            }

            $dept = Department::where('DepartmentId', $id);

            if (
                ($dept->first()->ClientId !== UserRole::ADMIN && $clientId !== UserRole::ADMIN)
                ||
                ($dept->first()->ClientId === UserRole::ADMIN && $clientId === UserRole::ADMIN)
            ) {
                $dept->update(['DeletedAt' => Carbon::now('UTC')]);
            }

            DB::commit();
            return true;
        } catch (Exception $e) {
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }


    private function hardwareRenewalYears($request)
    {
        try {
            $clientId = $this->authenticateClientId;
            $techCost = TechCost::where('ClientId', $clientId)->get();

            foreach ($techCost as $tech) {
                if ($tech->FirstPaymentDate && !$tech->RenewalDate && $tech->TechType === ItemTech::HARDWARE) {
                    TechCost::where(['ClientId' => $clientId])
                        ->update([
                            'RenewalDate' => Carbon::createFromFormat('Y-m-d', $tech->FirstPaymentDate, 'UTC')
                                ->addYears($request->HardwareProductLifeYears)
                                ->toDateTimeString()
                        ]);
                }
            }

            return Client::where('ClientId', $clientId)
                ->update(['HardwareProductLifeYears' => $request->HardwareProductLifeYears]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    private function storeCompanyInfo($request)
    {
        try {
            $q1Start = $q2Start = $q3Start = $q4Start = $q1End = $q2End = $q3End = $q4End = null;
            if ($request['Q4End']  != null) {
                // Parse Q4End into Carbon date object
                $q4End = Carbon::createFromFormat(CompanyIndustry::DATE_FORMAT_MDY, $request['Q4End']);

                // Calculate Q4 (Financial Year End) start and end dates
                // Q4 start is one year before Q4 end + 1 day
                $q4Start = getQuarterStartDate($q4End);
                // Calculate Q3 start and end dates
                $q3End = $q4Start->copy()->subDay(); // Q3 end is one day before Q4 start
                $q3Start = getQuarterStartDate($q3End); // Q3 start is three months before Q3 end + 1 day

                // Calculate Q2 start and end dates
                $q2End = $q3Start->copy()->subDay(); // Q2 end is one day before Q3 start
                $q2Start = getQuarterStartDate($q2End); // Q2 start is three months before Q2 end + 1 day

                // Calculate Q1 start and end dates
                $q1End = $q2Start->copy()->subDay(); // Q1 end is one day before Q2 start
                $q1Start = getQuarterStartDate($q1End); // Q1 start is three months before Q1 end + 1 day
            }

            // Merge calculated dates and other required values into the request
            $employees = str_replace(',', '', $request['Employees']);
            $revenue = str_replace(',', '', $request['Revenue']);
            $companyId = auth('api')->user()->userClientLink->CompanyId;
            $request->merge([
                'CompanyId' => $companyId,
                'Q1Start' => $q1Start ? $q1Start->toDateString() : null,
                'Q1End' => $q1End ? $q1End->toDateString() : null,
                'Q2Start' => $q2Start ? $q2Start->toDateString() : null,
                'Q2End' => $q2End ? $q2End->toDateString() : null,
                'Q3Start' => $q3Start ? $q3Start->toDateString() : null,
                'Q3End' => $q3End ? $q3End->toDateString() : null,
                'Q4Start' => $q4Start ? $q4Start->toDateString() : null,
                'Q4End' => $q4End ? $q4End->toDateString() : null,
                'Employees' => (int)$employees,
                'Revenue' => (float)$revenue,
            ]);

            // Update or create the CompanyIndustry record
            return CompanyIndustry::updateOrCreate(
                ['CompanyId' => $companyId],
                $request->all()
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getCompanyInfo()
    {
        try {
            $companyId = auth('api')->user()->userClientLink->CompanyId;
            return CompanyIndustry::where('CompanyId', $companyId)->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getIndustry()
    {
        try {
            return Industry::where('IndustryStatus', 'Active')
                ->orderBy('IndustryName')
                ->get(['IndustryId', 'IndustryCode', 'IndustryName']);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function validateDepartmentBulkData($request)
    {
        try {
            $clientId = $this->authenticateClientId;
            $validatedDepartmentsData = [];

            foreach ($request->Departments as $val) {
                $department       = (object)$val;
                // Check if array keys exist or not.
                $this->initializeValidateDepartmentDefaults($department);

                // Department validation
                $validationResult = $this->validateDepartmentData(
                    $department,
                    $this->authenticateClientId
                );
                $department->validationWarnings = implode(
                    ', ',
                    generateWarnings($validationResult["warnings"])
                );

                $department->validationErrors = implode(
                    ', ',
                    generateErrors($validationResult["errors"])
                );

                // Convert any null properties of the $department object to empty strings
                $department->department_name ??= '';
                $department->costCenter ??= '';
                $department->status ??= '';

                array_push($validatedDepartmentsData, $department);
            }
            return $validatedDepartmentsData;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    // get cost centers list with deparments name
    public static function getCostCenterList($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            return ClientDeptLink::join(DEPARTMENT_ALIAS, 'd.DepartmentId', '=', 'ClientDeptLink.DepartmentId')
                ->where('ClientDeptLink.ClientId', $clientId)
                ->whereNotNull('ClientDeptLink.CostCenter')
                ->when(
                    $request->SearchInput,
                    fn($q) =>
                    $q->whereRaw(
                        "CONCAT(ClientDeptLink.CostCenter,' - ',d.DepartmentName) LIKE ?",
                        ["%{$request->SearchInput}%"]
                    )
                )
                ->selectRaw(
                    "CONCAT(ClientDeptLink.CostCenter,' - ',d.DepartmentName)AS Label,
                            ClientDeptLink.CostCenter,
                            d.DepartmentName"
                )
                ->where('d.DepartmentStatus', Department::ACTIVE)
                ->orderBy('ClientDeptLink.CostCenter', 'asc')->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function saveDefaultBehaviours($request)
    {
        try {
            $clientId = $this->authenticateClientId;
            $params = $request->all();
            $params['ClientId'] = $clientId;
            $params['AutomaticDiscoveredAssets'] = $request->AutomaticDiscoveredAssets ? "1" : "0";
            $params['MostLikelyProduct'] = $request->MostLikelyProduct ? "1" : "0";

            // Filter parameters based on model fillable properties
            $model = new ClientDefaultBehaviour();
            $filteredParams = array_intersect_key($params, array_flip($model->getFillable()));

            $defaults = ClientDefaultBehaviour::where('ClientId', $clientId)->first();

            if ($request->UserId) {
                $itemAssigned = ItemAssigned::firstOrCreate(
                    ['UserId' => $request->UserId, 'ClientId' => $clientId]
                );
                $params['ItemAssignedId'] = $itemAssigned->ItemAssignedId;
            }

            if (!$defaults) {
                $params['CreatedBy'] = $this->authenticateUserId;
                $params['UpdatedBy'] = $this->authenticateUserId;
                return ClientDefaultBehaviour::create($filteredParams);
            } else {
                $params['UpdatedBy'] = $this->authenticateUserId;
                return ClientDefaultBehaviour::where('ClientId', $clientId)
                    ->update($filteredParams);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    /**
     * This function fetches the default behaviour settings for a client based on the provided
     * request. If the request contains a `ClientId`, it retrieves additional details
     * default department, location, and assignee name. If `ClientId` is not provided
     * in the request, the function uses the authenticated user's client information
     */
    private function getDefaultBehaviours($request)
    {
        try {
            $clientId = $request->ClientId
                ?? $this->authenticateClientId;

            $defaultBehaviour = ClientDefaultBehaviour::where('ClientId', $clientId)
                ->first();
            // If a ClientId is present in the request, fetch additional details
            if ($request->has('ClientId')) {
                // Get the department name based on the DepartmentId
                $defaultBehaviour->DefaultDepartment = Department::where(
                    'DepartmentId',
                    $defaultBehaviour->DepartmentId
                )->value('DepartmentName');
                // Get the location name based on the AddressBookId
                $addressBook = AddressBook::where(
                    'AddressBookId',
                    $defaultBehaviour->AddressBookId
                )->first();

                $defaultBehaviour->DefaultLocation = $addressBook->location
                    ->LocationTypeName;
                // Get the assignee name based on the ItemAssignedId
                $itemAssigned = new ItemAssigned();
                $defaultBehaviour->DefaultAssignee = $itemAssigned->getAssigneeName(
                    $defaultBehaviour->ItemAssignedId
                );
            }
            return $defaultBehaviour;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get tech hierarchy for leftside panel
     * fetch data from v_screen_1 view
     */
    public static function getDepartmentHierarchy($req)
    {
        try {
            if (isset($req->PartnerClientId) && $req->PartnerClientId) {
                $clientId = $req->PartnerClientId;
            } else {
                $userClient = UserClientLink::where('UserId', auth('api')->user()->UserId)->get();
                $clientId = $userClient[0]->ClientId; //clientId
            }

            $departmentName = $req->DepartmentName;

            $parentId = null;
            if ($departmentName) {
                $parentId = DB::table(CLIENTDEPTLINK_ALIAS)
                    ->leftJoin(DEPARTMENT_ALIAS, 'd.DepartmentId', '=', 'cd.DepartmentId')
                    ->where('cd.ClientId', '=', $clientId)
                    ->where('d.DepartmentName', $departmentName)
                    ->value('cd.DepartmentId');
            }

            $departments = DB::table('DepartmentHierarchy as dh')
                ->leftJoin(DEPARTMENT_ALIAS, function ($join) use ($clientId) {
                    $join->on('d.DepartmentId', '=', 'dh.DepartmentChildId')
                        ->where('dh.ClientId', '=', $clientId);
                })
                ->leftJoin(CLIENTDEPTLINK_ALIAS, function ($join) use ($clientId) {
                    $join->on('d.DepartmentId', '=', 'cd.DepartmentId')
                        ->where('cd.ClientId', '=', $clientId);
                })
                ->select(
                    'd.DepartmentId',
                    'd.DepartmentName',
                    DB::raw('parent.DepartmentName AS ParentName')
                )
                ->leftJoin('Department as parent', 'parent.DepartmentId', '=', 'dh.DepartmentParentId')
                ->where(function ($query) use ($parentId) {
                    if ($parentId) {
                        Paginator::currentPageResolver(function () {
                            return 1; // Default to page 1 if fetching child departments
                        });
                        // When DepartmentName is provided, filter by the specified parent ID
                        $query->where('dh.DepartmentParentId', $parentId);
                    } else {
                        // Otherwise, filter for departments with no parent (root departments)
                        $query->whereNull('dh.DepartmentParentId');
                    }
                })
                ->where('cd.ClientId', $clientId)
                ->whereNull('d.DeletedAt')  // Filter out deleted departments
                ->whereNull('cd.DeletedAt')
                ->orderBy('DepartmentName', 'ASC')
                ->where('dh.Status', '<>', ItemTech::DELETED)  // Exclude deleted items in hierarchy
                ->distinct();

            $departments = $departments->paginate($req->PerPage ?? 10);
            $departmentsArray = array();
            foreach ($departments as $department) {
                array_push($departmentsArray, $department);
            }

            // send data with groupname
            if ($departmentName) {
                $departmentsData = new stdClass;
                $departmentsData->{$departmentName} = $departmentsArray;
            } else {
                $departmentsData = $departmentsArray;
            }
            return $departmentsData;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function saveDefaultRenewalYear($request)
    {
        try {
            $clientId =  $this->authenticateClientId;

            // Step 1: Group TechGroupIds by TechTypeId
            $groupedTechGroups = $this->groupTechGroups($request->data);
            $techTypesId = array_keys($groupedTechGroups);

            // Step 2: Handle Deletion of Unused TechTypes
            $this->removeUnusedTechTypes(
                $clientId,
                $techTypesId,
                $this->authenticateUserId
            );

            // Step 3: Handle Deletion of Unused TechGroups
            foreach ($groupedTechGroups as $techTypeId => $techGroupIds) {
                $this->removeUnusedTechGroups(
                    $clientId,
                    $techTypeId,
                    $techGroupIds,
                    $this->authenticateUserId
                );
            }

            // Step 4: Update or Create Records for Tech Groups
            $this->updateOrCreateTechGroups(
                $request->data,
                $clientId,
                $this->authenticateUserId
            );

            return true;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function groupTechGroups($data)
    {
        try {
            $groupedTechGroups = [];
            foreach ($data as $row) {
                $techTypeId = $row['TechTypeId'];
                $techGroupIds = $row['TechGroupIds'];

                if (!isset($groupedTechGroups[$techTypeId])) {
                    $groupedTechGroups[$techTypeId] = [];
                }

                $groupedTechGroups[$techTypeId] = array_merge(
                    $groupedTechGroups[$techTypeId],
                    $techGroupIds
                );
            }

            // Ensure unique TechGroupIds for each TechTypeId
            foreach ($groupedTechGroups as $techTypeId => &$techGroupIds) {
                $techGroupIds = array_unique($techGroupIds);
            }

            return $groupedTechGroups;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function removeUnusedTechTypes($clientId, $techTypesId, $userId)
    {
        try {
            $existingTechTypes = ClientDefaultRenewalYear::where('ClientId', $clientId)
                ->where('RenewalYearsStatus', '<>', ItemTech::DELETED)
                ->pluck('TechTypesId')
                ->toArray();

            $techTypesToRemove = array_diff($existingTechTypes, $techTypesId);

            if (!empty($techTypesToRemove)) {
                ClientDefaultRenewalYear::where('ClientId', $clientId)
                    ->whereIn('TechTypesId', $techTypesToRemove)
                    ->update([
                        'RenewalYearsStatus' => ItemTech::DELETED,
                        'UpdatedBy' => $userId,
                    ]);
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function removeUnusedTechGroups($clientId, $techTypeId, $techGroupIds, $userId)
    {
        try {
            $existingGroups = ClientDefaultRenewalYear::where('TechTypesId', $techTypeId)
                ->where('ClientId', $clientId)
                ->where('RenewalYearsStatus', '<>', ItemTech::DELETED)
                ->pluck('TechGroupId')
                ->toArray();

            $groupsToRemove = array_diff($existingGroups, $techGroupIds);

            if (!empty($groupsToRemove)) {
                ClientDefaultRenewalYear::where('TechTypesId', $techTypeId)
                    ->where('ClientId', $clientId)
                    ->whereIn('TechGroupId', $groupsToRemove)
                    ->update([
                        'RenewalYearsStatus' => ItemTech::DELETED,
                        'UpdatedBy' => $userId,
                    ]);
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function updateOrCreateTechGroups($data, $clientId, $userId)
    {
        try {
            foreach ($data as $techGroups) {
                foreach ($techGroups['TechGroupIds'] as $techGroupId) {
                    ClientDefaultRenewalYear::updateOrCreate(
                        [
                            'ClientId' => $clientId,
                            'TechGroupId' => $techGroupId,
                            'TechTypesId' => $techGroups['TechTypeId']
                        ],
                        [
                            'Years' => $techGroups['Years'],
                            'RenewalYearsStatus' => ItemTech::ACTIVE,
                            'CreatedBy' => $userId,
                            'UpdatedBy' => $userId
                        ]
                    );
                }
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getDefaultRenewalYears()
    {
        try {
            $clientId =  $this->authenticateClientId;

            // Fetch data from the database
            $records = ClientDefaultRenewalYear::where('ClientId', $clientId)
                ->where('RenewalYearsStatus', ItemTech::ACTIVE)
                ->get(['TechTypesId', 'TechGroupId', 'Years']);

            // Transform the data into the desired format
            return $records->groupBy('TechTypesId')->flatMap(function ($group, $techTypeId) {
                // Group TechGroups by Years
                $groupedByYears = $group->groupBy('Years');

                // Create separate entries for each Years group
                return $groupedByYears->map(function ($items, $years) use ($techTypeId) {
                    return [
                        'TechTypeId' => $techTypeId,
                        'TechGroups' => $items->map(function ($item) {
                            return $item->TechGroupId;
                        })->values()->toArray(),
                        'Years' => $years
                    ];
                })->values();
            })->values();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getRenewalYearsByTechTypeAndGroup($request)
    {
        try {
            $clientId =  $this->authenticateClientId;
            // Fetch data from the database
            return ClientDefaultRenewalYear::where('ClientId', $clientId)
                ->where('RenewalYearsStatus', ItemTech::ACTIVE)
                ->where([
                    'TechGroupId' => $request->TechGroupId,
                    'TechTypesId' => $request->TechTypeId
                ])
                ->get(['Years']);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getDepartmentForAnyClient($clientId) {
        try {
            if (!$clientId) {
                return [];
            }
            return DB::table('Department')
                ->where('cdl.ClientId', $clientId)
                ->leftJoin('ClientDeptLink as cdl', function ($join) use ($clientId) {
                    $join->on('Department.DepartmentId', '=', 'cdl.DepartmentId')
                        ->where('cdl.ClientId', '=', $clientId);
                })
                ->where('Department.DepartmentStatus', Department::ACTIVE)
                ->whereNull('cdl.DeletedAt')
                ->selectRaw('
                    Department.DepartmentId as DepartmentId,
                    Department.ClientId as DeptCreatedByClientId,
                    cdl.ClientId as DeptLinkedClientId,
                    Department.DepartmentName,
                    Department.DepartmentStatus as DepartmentStatus
                ')
                ->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function updateEndOfLife($request) {
        try {
            $userId = auth('api')->user()->UserId;
            $updateProduct = DB::table('BrandProductMaster')
                ->where('BrandProductId', $request->BrandProductId)
                ->update([
                    'EndOfLife' => $request->EndOfLife,
                    'UpdatedBy' => $userId
                ]);
            if ($updateProduct) {
                event(new ProductDataQueuedEvent(
                    [
                        'id' => $request->BrandProductId,
                        'BrandProductId' => $request->BrandProductId,
                        'EndOfLife' => $request->EndOfLife,
                        'UpdatedBy' => $userId,
                    ],
                    'update', $userId)
                );
            }
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
}
