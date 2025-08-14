<?php

namespace App\Http\Controllers\api\v8;

use App\Services\v8\OrganizationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyIndustryRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Department;
use App\Models\User\UserRole;
use App\Rules\CheckDepartmentUsed;
use App\Rules\DepartmentList;
use App\Events\v8\ExportFiles;
use App\Http\Requests\DefaultRenewalYearRequest;
use App\Models\User\User;

class OrganizationController extends Controller
{
    /**
     * @var string
     */
    protected $startExecutionTime;

    /**
     * @var object
     */
    protected $response;

    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var int
     */
    protected $status = Response::HTTP_OK;
    private const REQUIRED_IN_0_1 = 'required|in:0,1';

    /**
     * @var \App\Services\v8\OrganizationService
     */
    protected $organizeService;


    public function __construct()
    {
        $this->startExecutionTime = microtime(true);
        $this->organizeService = new OrganizationService();
    }

    //update assetIdConfig yes/no
    public function assetConfig(request $request)
    {
        try {
            $validator = Validator::make(
                $request->all(),
                ([
                    'assetld_config' => explode('|', self::REQUIRED_IN_0_1),
                    'employee_config' => explode('|', self::REQUIRED_IN_0_1),
                    'location_config' => explode('|', self::REQUIRED_IN_0_1)
                ])
            );

            if ($validator->fails()) {
                $errors = $validator->errors();
                return response()->json(
                    ['errors' => $errors],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $this->response = $this->organizeService->getAction(
                $request,
                'saveAssetConfig'
            );

            $this->message = trans('message.organization_settings_updated');

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // get assetConfig values
    public function getAssetConfig(request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                "getAssetConfig"
            );
            $this->message = trans('message.get_org_config');
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // Get pre provided department list
    public function getPresetDepartmentList()
    {
        try {
            // Get department list
            $this->response = Department::where('ClientId', UserRole::ADMIN)
                ->orderBy('DepartmentName', 'ASC')
                ->get();

            if (empty($this->response)) {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = trans('message.no_pre_set_department_exits');
                return $this->sendError($this->message, $this->status);
            }

            $this->message = trans('message.pre_set_department_list');
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // Add custom department
    public function addDepartment(Request $request)
    {
        // ClientId and departmentId combination should be saved into the clientDeptLink table also
        try {
            $this->response = $this->organizeService->getAction($request, 'addDepartment');

            if ($this->response === false) {
                return $this->sendError(
                    trans('message.department_already_exists'),
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    $this->executionTime(
                        $this->startExecutionTime,
                        $this->calculateTime()
                    )
                );
            }

            $this->message = trans('message.add_your_department');
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e, '', $e->getCode());
        }
    }

    // Get pre set and custom added departments in dropdown (Team member screen)
    public function getPreSetAndCustomDepartments(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'getPreSetAndCustomDepartmentsList'
            );

            $this->message = "Pre set and Custom departments fetched successfully";

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // Edit department
    public function editDepartment(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'departmentId' => 'required',
                'department_name' => [
                    'required',
                    new DepartmentList($request->departmentId),
                    new CheckDepartmentUsed(
                        $request->departmentId,
                        $request->status,
                        $request->clientId
                    )
                ],
                'status' => explode('|', self::REQUIRED_IN_0_1),

            ]);
            if ($validator->fails()) {
                $errors = $validator->errors();
                return response()->json(
                    ['errors' => $errors],
                    Response::HTTP_BAD_REQUEST
                );
            }
            $this->organizeService->getAction($request, 'editDepartment');
            $this->message = "Department updated successfully";

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    //get department by id
    public function getDepartmetById(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'departmentId' => 'required'
            ]);

            if ($validator->fails()) {
                $errors = $validator->errors();
                return response()->json(
                    ['errors' => $errors],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $this->response = $this->organizeService->getAction(
                $request,
                'getDepartmetById'
            );

            $this->message = 'Department by id fetched successfully';

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // listing, search, filter department apis
    public function listingDepartments(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'listingDepartments'
            );

            $this->message = "success";

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // listing, search, filter department apis
    public function getDepartmentsDropdown(Request $request)
    {
        try {
            $this->response = $this->organizeService->getDepartmentsDropdown($request);
            $this->message = "success";

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // Get notification days in dropdown
    public function getdaysDropdown(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'getdaysDropdown'
            );
            $this->message = "success";
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // Get notification days
    public function notificationDays(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'notificationDays'
            );
            $this->message = "Notification days fetched successfully";
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // Update notification days
    public function updateNotificationDays(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'notificationDaysId' => 'required'
            ]);

            if ($validator->fails()) {
                $errors = $validator->errors();
                return response()->json(
                    ['errors' => $errors],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $this->organizeService->getAction($request, 'updateNotificationDays');
            $this->message = "Notification days updated successfully";

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    public function destroyDepartment($id)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $id,
                'deleteDepartment'
            );

            // It means that you can't delete the department as it is already in use
            if ($this->response === User::CAN_NOT_DELETED) {
                return $this->sendError(
                    __('message.already_in_use', ['name' => 'Department']),
                    Response::HTTP_BAD_REQUEST,
                    $this->executionTime(
                        $this->startExecutionTime,
                        $this->calculateTime()
                    )
                );
            }

            return $this->sendResponse(
                __('message.deleted_successfully', ['name' => 'Department']),
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    /**
     * update default renewal date
     */
    public function hardwareRenewalYears(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'hardwareRenewalYears'
            );

            return $this->sendResponse(
                __('message.updated_successfully', ['name' => 'Hardware renewal years']),
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    /**
     * Store Organization Company Details
     *
     * @param CompanyIndustryRequest $request
     * @return \Illuminate\Http\JsonResponse|mixed
     */
    public function storeOrganizationCompanyInfo(CompanyIndustryRequest $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'storeCompanyInfo'
            );

            return $this->sendResponse(
                __('message.updated_successfully', ['name' => 'Company financial data']),
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Get Organization Company Details
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|mixed
     */
    public function getOrganizationCompanyInfo(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'getCompanyInfo'
            );

            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Company financial data']),
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Get NAICS Industry Data
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|mixed
     */
    public function getIndustry(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction($request, 'getIndustry');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'NAICS industry code list']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Validate the bulk data for the departments
     *
     */
    public function validateDepartmentBulkData(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'validateDepartmentBulkData'
            );

            return $this->sendResponse(
                __('message.validated_successfully'),
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Adding the bulk data for the departments
     *
     */
    public function insertBulkDepartment(Request $request)
    {
        try {
            $response = [];
            $loggedInUser = auth('api')->user();
            $userId = $loggedInUser->UserId;
            $clientId = $loggedInUser->userClientLink->ClientId;

            foreach ($request->Departments as $value) {
                // Only selecting values without any errors
                if (!$value['validationErrors']) {
                    $value['clientId'] = $clientId;

                    // ***** Check if request of bulk edit or not ***** //
                    if (isset($value['departmentId']) && $value['departmentId'] != null) {
                        // Department bulk edit request only contain DepartmentId, not bulk insert
                        $this->response = $this->organizeService->getAction(
                            (object)$value,
                            'editDepartment',
                            'bulkImport'
                        );
                    } else {
                        $this->response = $this->organizeService->getAction(
                            (object)$value,
                            'addDepartment',
                            'bulkImport'
                        );
                    }

                    if (isset($this->response['errors']) && $this->response['errors']) {
                        $value['validationErrors'] = $this->response['errors'];
                        $value['Upload'] = 'Upload failed';
                        array_push($response, $value);
                    } else {
                        $value['Upload'] = 'Upload successful';
                        array_push($response, $value);
                    }
                } else { // else return upload failed messages
                    $value['Upload'] = 'Upload failed';
                    array_push($response, $value);
                }
            }

            /**
             * Update Redis and socket once for all bulk updates at the end of the function,
             * rather than for each value individually.
             */
            ExportFiles::dispatch(
                DEPARTMENT_LISTING,
                [],
                $loggedInUser,
                CREATE,
                $userId,
                ''
            );
            updateUserRedis($userId);

            return $this->sendResponse(
                __('message.validated_successfully'),
                $this->status,
                $response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // Get all cost centers for add technology dropdown
    public function getCostCenterList(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'getCostCenterList'
            );

            $this->message = __('message.fetched_successfully', ['name' => 'Cost centers']);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // Get all cost centers for add technology dropdown
    public function saveDefaultBehaviours(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'saveDefaultBehaviours'
            );

            $this->message = __('message.created_successfully', ['name' => 'Default behaviours']);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // Get all cost centers for add technology dropdown
    public function getDefaultBehaviours(Request $request)
    {
        try {
            $this->response = $this->organizeService->getAction(
                $request,
                'getDefaultBehaviours'
            );

            $this->message = __('message.fetched_successfully', ['name' => 'Default behaviours']);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    public function getDepartmentHierarchy(Request $request)
    {
        try {
            $this->response = $this->organizeService->getDepartmentHierarchy($request);

            if ($this->response) {
                $message = __('message.department_hierarchy_fetched_successfully');
            } else {
                $message = __('message.no_department_hierarchy_found');
            }

            return response()->json([
                'data' => $this->response,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function saveDefaultRenewalYear(DefaultRenewalYearRequest $request)
    {
        try {
            $this->response = $this->organizeService->saveDefaultRenewalYear($request);
            $this->message = __('message.updated_successfully', ['name' => DEFAULT_RENEWAL_YEARS]);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    public function getDefaultRenewalYears()
    {
        try {
            $this->response = $this->organizeService->getDefaultRenewalYears();
            $this->message = __('message.fetched_successfully', ['name' => DEFAULT_RENEWAL_YEARS]);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    public function getRenewalYearsByTechTypeAndGroup(Request $request)
    {
        try {
            $this->response = $this->organizeService->getRenewalYearsByTechTypeAndGroup($request);
            $this->message = __('message.fetched_successfully', ['name' => DEFAULT_RENEWAL_YEARS]);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getDepartmentForAnyClient($clientId) {
        try {
            $this->response = $this->organizeService->getDepartmentForAnyClient($clientId);
            $this->message = __('message.fetched_successfully', ['name' => 'Department']);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function updateEndOfLife(Request $request) {
        try {
            $validator = Validator::make($request->all(), [
                'EndOfLife' => 'required',
                'BrandProductId' => 'required'
            ]);

            if ($validator->fails()) {
                $errors = $validator->errors();
                return response()->json(
                    ['errors' => $errors],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $this->response = $this->organizeService->updateEndOfLife($request);
            $this->message = __('message.updated_successfully', ['name' => 'EndOfLife']);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
}
