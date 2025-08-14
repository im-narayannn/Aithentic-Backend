<?php

namespace App\Services\v1;

use App\Jobs\v1\UpdateUserRedis;
use App\Events\v1\ExportFiles;
use App\Models\Address\AddressBook;
use App\Models\Clients\Client;
use App\Models\Clients\ClientDeptLink;
use App\Models\User\UserClientLink;
use App\Models\Department;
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
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;
use App\Rules\DepartmentList;
use App\Rules\CheckDepartmentUsed;

class OrganizationService
{
    protected $response = [];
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
        }
        return $this->response;
    }
    // Organization asset config (upper section) save api
    private function saveAssetConfig($request)
    {
        $asset_config_value = $request->get('assetld_config');
        $employee_config_value = $request->get('employee_config');
        $location_config_value = $request->get('location_config');
        // get client id
        $userClient = UserClientLink::where('UserId', auth('api')->user()->UserId)->get();
        $client_id = $userClient[0]->ClientId;

        Client::where('ClientId', $client_id)->update(array(
            'AssetIdConfig' => $asset_config_value,
            'EmployeeIdConfig' => $employee_config_value,
            'LocationIdConfig' => $location_config_value

        )); //update
        Alert::where('ClientId', $client_id)
            ->whereIn('AlertSourceTypeId', [16])
            ->update(['Status' => 'Deleted', 'IsRead' => 1]);
        UpdateUserRedis::dispatch(auth('api')->user()->UserId);
        // updateUserRedis($user->UserId);
        //update locationreference as clientid+addressbookid if locationid is system generated
        if ($location_config_value) {
            $addressBookId = auth('api')->user()->userClientLink->userClient->companyClientLink->company->AddressId;
            AddressBook::where('AddressBookId', $addressBookId)
                ->update(['LocationReference' => $client_id . "" . $addressBookId]);
        }
        return true;
    }

    // Organization asset config get api
    private function getAssetConfig()
    {
        $userClient = UserClientLink::where('UserId', auth('api')->user()->UserId)->get();
        $client_id = $userClient[0]->ClientId; //clientId
        //get asset employee location checkbox values
        return Client::where('ClientId', $client_id)->get();
    }

    // Add custom department
    private function addDepartment($request, $isBulkImport)
    {
        $response = ['errors' => __('message.already_exists', ['name' => 'Department'])];
        $user = auth('api')->user();
        if (empty($user->LanguageId)) {
            $language_id = null;
        } else {
            $language_id = $user->LanguageId;
        }
        $clientId        = $request->clientId;
        $departmentName  = $request->department_name;
        if($request->status == 'Active' || $request->status == 'Inactive'){
            $request->status = $request->status == 'Active' ? '1' : '0';
        }
        $data = Department::where(['DepartmentName' => $departmentName])
                    ->get();// department with same name can exist in department table with differnt client id
        if (($data->where('ClientId', '!=', UserRole::ADMIN)->count() &&
                !$data->where('ClientId', UserRole::ADMIN)->count()) ||
                    !$data->count()) { // Check if department is exist with Admin
            if (!$data->where('ClientId', '=', $clientId)->count() ||
                    !$data->count()) { // If not, then add department in department table
                $addDepartment = Department::create([
                    'DepartmentName' => $request->department_name,
                    'LanguageId' => $language_id,
                    'ClientId' => $request->clientId,
                    'DepartmentStatus' => $request->status
                ]);

                $last_department_id = $addDepartment->DepartmentId; // Get DepartmentId from department table

                // Add departmentId in ClientDeptLink table
                ClientDeptLink::create([
                    'DepartmentId' => $last_department_id,
                    'ClientId' => $request->clientId,
                    'CostCenter' => $request->costCenter
                ]);

                if (!$isBulkImport) {
                    ExportFiles::dispatch(DEPARTMENT_LISTING, [], $user, CREATE, $user->UserId, '');
                    updateUserRedis($user->UserId);
                }
                return $addDepartment;
            } else {
                $data = $data->where('ClientId', '=', $clientId)->first();
                $clientDeptData = ClientDeptLink::where(['DepartmentId' => $data->DepartmentId,
                        'ClientId' => $clientId])->withTrashed()->first();
                if($clientDeptData && !is_null($clientDeptData->DeletedAt)){
                    Department::where('DepartmentId', $data->DepartmentId)
                        ->update(['DepartmentStatus' => $request->status, 'DeletedAt' => null]);
                    ClientDeptLink::where([
                        'DepartmentId' => $data->DepartmentId,
                        'ClientId' => $clientId])
                    ->withTrashed()->update(['CostCenter' => $request->costCenter, 'DeletedAt' => null]);
                    if (!$isBulkImport) {
                        ExportFiles::dispatch(DEPARTMENT_LISTING, [], $user, CREATE, $user->UserId, '');
                    }
                    return ['errors' => false];
                }
                // Department already exist in Department table with this ClientId
                // Return error-only message if bulk import
                if($isBulkImport){
                    return $response;
                }
                throw new \Exception( //NOSONAR
                    __('message.already_exists',
                    ['name' => 'Department']), Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        } else {
            $data = $data->where('ClientId', ADMIN_CLIENT_ID)->first();
            if(!$data || $data->DepartmentStatus !== $request->status) {
                $department = Department::create([
                    'DepartmentName' => $request->department_name,
                    'LanguageId' => $language_id,
                    'ClientId' => $request->clientId,
                    'DepartmentStatus' => $request->status
                ]);
            }
            // Check if department is exist in ClientDeptLink with this ClientId
            $getClientLinkDept = ClientDeptLink::where('DepartmentId', $data->DepartmentId)
                ->where('ClientId', $clientId)->withTrashed()->first();
            if (($getClientLinkDept && !is_null($getClientLinkDept->DeletedAt)) || is_null($getClientLinkDept)) {
                $addDepartment = ClientDeptLink::withTrashed()->updateOrCreate([
                    'DepartmentId' => $data->DepartmentId,
                    'ClientId' => $clientId
                ], [
                    'DepartmentId' => isset($department) ? $department->DepartmentId : $data->DepartmentId,
                    'CostCenter' => $request->costCenter,
                    'DeletedAt' => null
                ]);
                if (!$isBulkImport) {
                    ExportFiles::dispatch(DEPARTMENT_LISTING, [], $user, CREATE, $user->UserId, '');
                    updateUserRedis($user->UserId);
                }
                return $addDepartment;
            } else {
                // Department already exist in ClientDeptLink table with this ClientId
                // Return error-only message if bulk import
                if($isBulkImport){
                    return $response;
                }
                throw new \Exception( //NOSONAR
                    __('message.already_exists', ['name' => 'Department']), Response::HTTP_UNPROCESSABLE_ENTITY); 
            }
        }
    }

    // Get custom department added by user
    public static function getCustomDepartmentsList($user, $request)
    {

        $user_id = $user->UserId;
        $userClient = UserClientLink::where('UserId', $user_id)->get();
        $client_id = $userClient[0]->ClientId; //clientId

        return Department::where('ClientId', '<>', null)
                ->where('ClientId', $client_id)
                ->Paginate($request->PerPage ? $request->PerPage : Department::PAGE_COUNT_10);
    }

    // Get pre set and custom added department list
    private function getPreSetAndCustomDepartmentsList()
    {
        $userClient = UserClientLink::where('UserId', auth('api')->user()->UserId)->get();
        $client_id = $userClient[0]->ClientId; //clientId
        $pre_set_department_list = Department::where('ClientId', UserRole::ADMIN)->get(); //pre set departments
        //fetch dept ids which are created by members having same client id
        $departmentCreatedByMembers = ClientDeptLink::where('ClientId', $client_id)
            ->pluck('DepartmentId')->all();

        // find ids in dept table
        $deptList = Department::whereIn('DepartmentId', $departmentCreatedByMembers)
                ->where('DepartmentStatus', Department::ACTIVE)->get();

        return $pre_set_department_list->push(...$deptList)->unique('DepartmentName')->values()->all();
    }

    // Get filter departments all/active/inactive
    public static function getFilterDepartments($user, $request)
    {

        $user_id = $user->UserId;
        $userClient = UserClientLink::where('UserId', $user_id)->get();
        $client_id = $userClient[0]->ClientId; //clientID

        $result = Department::query();
        $records = [];
        $value = '';

        if ($request->get('status')) {
            if (($request->get('status')) == 'active' ? $value = 1 : $value = 0) {
                $result->where('DepartmentStatus', $value)->where('ClientId', $client_id);
            }
        } else {
            $result->where('ClientId', '<>', null)->where('ClientId', $client_id);
        }

        $records = $result->paginate(10);
        return $records;
    }

    // Search custom added departments
    public static function searchDepartment($user, $request)
    {

        $user_id = $user->UserId;
        $userClient = UserClientLink::where('UserId', $user_id)->get();
        $client_id = $userClient[0]->ClientId; //clientID

        if ($request->get('searchTerm')) {
            $searchTerm = $request->get('searchTerm');
        } else {
            $searchTerm = '';
        }
        return Department::where('DepartmentName', 'LIKE', "%{$searchTerm}%")
                    ->where('ClientId', $client_id)
                    ->paginate($request->PerPage ? $request->PerPage : Department::PAGE_COUNT_10);
    }

    // Edit department
    private function editDepartment($request, $isBulkImport)
    {
        try {
            DB::beginTransaction();
            $getDeptClientId = Department::where('DepartmentId', $request->departmentId)->first();
            if ($getDeptClientId->ClientId === UserRole::ADMIN) {
                // Create new department
                if($request->department_name !== $getDeptClientId->DepartmentName ||
                    $request->status !== $getDeptClientId->DepartmentStatus) {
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
            }

            if($getDeptClientId->ClientId !== UserRole::ADMIN) {
                Department::where('DepartmentId', $request->departmentId)->update(array(
                    'DepartmentName' => $request->department_name,
                    'DepartmentStatus' => $request->status
                ));
                ClientDeptLink::where([
                    'DepartmentId' => $request->departmentId,
                    'ClientId' => $request->clientId
                ])->update([
                    'CostCenter' => $request->costCenter,
                ]);
            }

            /**
             * Update Redis only if requested for a single update, not for bulk updates.
             * For bulk updates, this same function is called within the parent function.
             */
            if (!$isBulkImport) {
                updateUserRedis(auth('api')->user()->UserId);
            }

            DB::commit();
            return true;
        } catch (Exception $e) {
            if (isset($isBulkImport) && $isBulkImport!=null) {
                return ['errors' => $e->getMessage()];
            }
            throw new Exception($e->getMessage());
        }
    }

    //get department by id
    private function getDepartmetById($request)
    {
        return  Department::where('DepartmentId', $request->departmentId)->get();
    }

    // Custom departmets listing, search, filtering
    public function listingDepartments($request, $param = null)
    {
        // Getting sorting column and value:-
        $sort = getSorting($request->Sort, 'Department.DepartmentName', 'desc');
        // fetch partner department to invite partner contact
        if(isset($request->PartnerClientId) && $request->PartnerClientId) {
            $client_id = $request->PartnerClientId;
        } else {
            $userClient = UserClientLink::where('UserId', auth('api')->user()->UserId)->get();
            $client_id = $userClient[0]->ClientId; //clientId
        }

        //  List of all Departments:-
        if ($param == 'department-wizards') {
            return Department::query();
        }

        // roles variable will fetch admin and user created departments
        // but if PartnerClientId is requested
        //then it is sure we need to fetch only departments which are created by partner
        // as this is partner contact invitation
        if(isset($request->PartnerClientId) && $request->PartnerClientId) {
            $roles = [$request->PartnerClientId];
        } else {
            $roles = $request->ClientId ? [$request->ClientId] : [$client_id, UserRole::ADMIN];
        }

        // Departments Filters:-
        return Department::where(fn($q) => $q->whereIn('Department.ClientId', $roles)
            ->orWhere('cd.ClientId', $client_id))
            ->leftjoin('ClientDeptLink as cd', function ($join) use ($client_id) {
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
            ->groupByRaw('3')
            ->orderBy($sort['Column'], $sort['Value'])
            ->when($request->PerPage === INFINITE, fn ($q) => $q->get(), fn ($q) => $q->paginate($request->PerPage));
    }

    private function getdaysDropdown()
    {
        return  DB::table('NotificationMetadata')->get();
    }

    private function notificationDays()
    {
        $userClient = UserClientLink::where('UserId', auth('api')->user()->UserId)->get();
        return Client::where('ClientId', '<>', null)->where('ClientId', $userClient[0]->ClientId)->get();
    }

    private function updateNotificationDays($request)
    {
        return Client::where('ClientId', $request->ClientId)->update(array(
            'DbNotificationDays' => $request->notificationDaysId
        ));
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
                $user = User::where('ClientDeptLinkId', $clientDeptLink->ClientDeptLinkId)->first();
            } else {
                $clientDeptLink = ClientDeptLink::where(
                    [
                        'DepartmentId' => $id
                    ]
                )->withTrashed()->pluck('ClientDeptLinkId')->toArray();
                if ($clientDeptLink) {
                    $user = User::whereIn('ClientDeptLinkId', $clientDeptLink)->first();
                } else {
                    $user = null;
                }
            }
            $itemTech = ItemTech::where(['ClientId' => $clientId, 'DepartmentId' => $id])->first();
            if ($itemTech || $user) {
                DB::rollBack();
                throw new Exception(__('message.already_in_use', ['name' => 'Department'])); //NOSONAR
            }
            if ($clientId !== UserRole::ADMIN) {
                ClientDeptLink::where('ClientDeptLinkId', $clientDeptLink->ClientDeptLinkId)->delete();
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private function hardwareRenewalYears($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $techCost = TechCost::where('ClientId', $clientId)->get();
            foreach ($techCost as $tech) {
                if ($tech->FirstPaymentDate && !$tech->RenewalDate && $tech->TechType === ItemTech::HARDWARE) {
                    TechCost::where(['ClientId' => $clientId])
                        ->update([
                            'RenewalDate' => Carbon::createFromFormat('Y-m-d', $tech->FirstPaymentDate, 'UTC')
                                ->addYears($request->HardwareProductLifeYears)->toDateTimeString()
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
            if($request['Q4End']  != null) {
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
            $request->merge([
                'CompanyId' => auth('api')->user()->userClientLink->CompanyId,
                'Q1Start' => $q1Start ? $q1Start->toDateString() : null,
                'Q1End' => $q1End ? $q1End->toDateString(): null,
                'Q2Start' => $q2Start ? $q2Start->toDateString() : null,
                'Q2End' => $q2End ? $q2End->toDateString() : null,
                'Q3Start' => $q3Start ? $q3Start->toDateString() : null,
                'Q3End' => $q3End ? $q3End->toDateString() : null,
                'Q4Start' => $q4Start ? $q4Start->toDateString() : null,
                'Q4End' => $q4End ? $q4End->toDateString() : null,
                'Employees' => (int)$employees,
                'Revenue' => (double)$revenue,
            ]);

            // Update or create the CompanyIndustry record
            return CompanyIndustry::updateOrCreate(
                ['CompanyIndustryId' => $request->CompanyIndustryId],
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
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $validatedDepartmentsData = [];
            $statusMap = ['0', '1', 'Active', 'Inactive'];
            foreach ($request->Departments as $val) {
                $department       = (object)$val;
                $error            = [];
                $warning          = [];
                $clientLinkExists = '';
                // Check if array keys exist or not.
                $department->department_name ??= null;
                $department->costCenter ??= null;
                $department->status ??= null;
                $department->departmentId ??= null;

                // Department name validation
                if (!$department->department_name) {
                    // If department name is empty
                    array_push($error, __('message.is_missing', ['name' => 'Department Name']));
                } else {
                    // Check if department is already exists in the department table with client or not
                    $isDepartmentExists = Department::where([
                            'DepartmentName' => $department->department_name,
                            'ClientId' => $clientId, 'DeletedAt' => null
                        ])->when($department->departmentId,
                            fn ($q) => $q->where('DepartmentId', '<>', $department->departmentId)
                        )->first();
                    // Check if department already exists in the ClientDeptLink table,
                    // meaning it was previously created by an administrator and linked
                    // with the currently logged-in client
                    $clientDeptLink = Department::where([
                            'DepartmentName' => $department->department_name,
                            'ClientId' => UserRole::ADMIN
                        ])->when($department->departmentId,
                            fn ($q) => $q->where('DepartmentId', '<>', $department->departmentId))
                        ->first();
                    if ($clientDeptLink != null) {
                        $clientLinkExists = ClientDeptLink::where([
                            'DepartmentId' => $clientDeptLink->departmentId,
                            'ClientId' => $clientId,
                            'DeletedAt' => null
                        ])->first();
                    }
                    if ($isDepartmentExists || $clientLinkExists) {
                        array_push($error, __('message.already_exists', ['name' => 'Department']));
                    }
                }

                // Cost center validation
                if (!$department->costCenter) {
                    array_push($warning, __('message.is_missing', ['name' => 'Cost Center']));
                }

                // Status validation
                if($department->status != ''){
                    if(!in_array($department->status, $statusMap)){
                        array_push($error,
                            __('message.value_must_be', ['name' => 'Status', 'value' => 'Active or Inactive']));
                    }
                }else{
                    array_push($error, __('message.is_missing', ['name' => 'Status']));
                }


                $department->validationWarnings = implode(', ', $warning);
                $department->validationErrors = implode(', ', $error);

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
        $clientId = auth('api')->user()->userClientLink->ClientId;
        return ClientDeptLink::join('Department as d', 'd.DepartmentId', '=', 'ClientDeptLink.DepartmentId')
            ->where('ClientDeptLink.ClientId', $clientId)
            ->whereNotNull('ClientDeptLink.CostCenter')
            ->when(
                $request->SearchInput,
                fn ($q) =>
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
    }

    private function saveDefaultBehaviours($request) {
        try {
            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;
            $params = $request->all();
            $params['ClientId'] = $clientId;
            $params['AutomaticDiscoveredAssets'] = $request->AutomaticDiscoveredAssets ? "1" : "0";
            $params['MostLikelyProduct'] = $request->MostLikelyProduct ? "1" : "0";
            $defaults = ClientDefaultBehaviour::where('ClientId', $clientId)->first();

            if($request->UserId) {
                $itemAssigned = ItemAssigned::firstOrCreate(['UserId' => $request->UserId, 'ClientId' => $clientId]);
                $params['ItemAssignedId'] = $itemAssigned->ItemAssignedId;
            }

            if(!$defaults) {
                $params['CreatedBy'] = $user->UserId;
                $params['UpdatedBy'] = $user->UserId;
                return ClientDefaultBehaviour::create($params);
            } else {
                $params['UpdatedBy'] = $user->UserId;
                return ClientDefaultBehaviour::where('ClientId', $clientId)->update($params);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getmessage()); //NOSONAR
        }
    }

    private function getDefaultBehaviours() {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            return ClientDefaultBehaviour::where('ClientId', $clientId)->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getmessage()); //NOSONAR
        }
    }
}
