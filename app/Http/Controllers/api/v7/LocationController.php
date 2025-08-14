<?php

namespace App\Http\Controllers\api\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\v7\Location as locationService;
use App\Http\Requests\LocationRequest;
use App\Http\Requests\FilterLocationRequest;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class LocationController extends Controller {

    /**
     * @var object $user
     */
    protected $user;

    /**
     * @var array $response
     */
    protected $response = [];

    /**
     * @var int $status
     */
    protected $status = Response::HTTP_OK; // 200

    /**
     * @var string $message
     */
    protected $message = '';

    /**
     * @var time $startExecutionTime
     */
    protected $startExecutionTime;

    /**
     * @var object $getLocation
     */
    protected $getLocation;

    /**
     * @var \App\Services\v7\Location
     */
    protected $location;

    /**
     * initializing services and variables
     */
    public function __construct(locationService $location) {
        $this->location = $location;
        $this->startExecutionTime = microtime(true);
        $this->user = auth('api')->user();
    }

    /**
     * This is used to store or update location
     *
     * @param LocationRequest $request
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function storeOrUpdate(LocationRequest $request) {
        try {
            if ($request->get('Type') != 'Update') {
                // request statement failed, then store call
                $this->message = trans('message.location_created_successfully');
                $this->response = $this->location->getAction($request, "store");

                if (!$this->response) {
                    $this->message = trans('message.problem_occured_while_creating_location');
                    return $this->sendError($this->message, $this->status);
                }

                return $this->sendResponse(
                    $this->message,
                    $this->status,
                    $this->response,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }

            // next to update check
            $this->response = $this->location->getAction($request, "update");

            // response check
            $this->status = (empty($this->response)) ? Response::HTTP_UNPROCESSABLE_ENTITY : $this->status;
            $this->message = (empty($this->response))
                ? trans('message.problem_occured_while_creating_location')
                : trans('message.location_updated_successfully');

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // delete Location
    public function delete(Request $request) {
        $validator = Validator::make($request->all(), ['Id' => ['required']]);
    
        if ($validator->fails()) {
            $this->message = trans('message.id_is_requried');
            return $this->sendError($this->message, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    
        try {
            $this->response = $this->location->delete($request, true);
    
            // delete location
            if (!$this->response) {
                $this->message = trans('message.cannot_delete_location');
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
            } else {
                $this->message = trans('message.location_deleted_successfully');
            }
    
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // activate or deactivate location
    public function activateDeactivateLocation(Request $request) {
        $this->validate(
            $request,
            [
                'Id' => 'required|exists:LocationType,LocationTypeId',
                'Status' => 'required'
            ],
            [
                'Id.required' => trans('message.id_is_requried'),
                'status.required' => trans('message.status_is_requried')
            ]
        );

        try {
            $data = [];

            $data = $this->location->delete($request, false);
            if (!$data) {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = trans('message.cannot_inactive_location');
            } else {
                $status = Response::HTTP_OK;
                $message = __('message.status_updated_successfully');
            }

            return response()->json([
                'status' => $status,
                'message' => $message,
            ], $status);
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // get location
    public function getLocation(Request $request) {
        try {
            $this->response = $this->location->getAction(
                (object)$request->all(),
                'getLocation'
            );

            if (empty($this->response)) {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = trans('message.problem_occured_while_fetching_location');
                return $this->sendError($this->message, $this->status);
            }

            $this->message = 'success';

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    public function find(LocationRequest $request) {
        try {
            $this->response = $this->location->getAction($request->get('Id'), 'find');

            if (empty($this->response)) {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = trans('message.no_location_found_with_id');
                return $this->sendError($this->message, $this->status);
            }

            $this->message = trans('message.location_fetched_successfully');

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // get location grouped by name
    public function getLocationGroupedByName(Request $request) {
        try {
            $this->response = $this->location->getAction($request, 'getLocationGroupedByName');
    
            if (empty($this->response)) {
                // If location not found
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = trans('message.problem_occured_while_fetching_location');
                return $this->sendError($this->message, $this->status);
            }
    
            $this->message = 'success';
    
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // get location in ascending or descending order
    public function getLocationInAscDescOrder(Request $request) {
        try {
            $this->response = $this->location->getAction(
                (object)$request->all(),
                'getLocationInAscDescOrder'
            );
    
            if (empty($this->response)) {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = trans('message.problem_occured_while_fetching_location');
                return $this->sendError($this->message, $this->status);
            }
    
            $this->message = 'success';
    
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }


    // Get Location For Dropdown
    public function getLocationForDropdown(Request $request) {
        try {
            $this->response = $this->location->getAction(
                $request,
                'getLocationDropdown'
            );

            if (empty($this->response)) {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = trans(
                    'message.problem_occured_while_fetching_location'
                );
                return $this->sendError($this->message, $this->status);
            }

            $this->message = 'success';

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

    // Get location filter according to country state City
    public function getLocationFilterCountryStateCity(FilterLocationRequest $request) {
        try {
            $this->response = $this->location->getAction(
                $request,
                'getLocationFilter'
            );
    
            if (empty($this->response)) {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = trans(
                    'message.problem_occured_while_fetching_location'
                );
                return $this->sendError($this->message, $this->status);
            }
    
            $this->message = 'success';
    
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

    // Get location filter by names for Partner and Team Member
    public function getLocationNames(Request $request) {
        try {
            $this->response = $this->location->getAction(
                $request,
                'getLocationNames'
            );
    
            if (empty($this->response)) {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = trans(
                    'message.problem_occured_while_fetching_location'
                );
                return $this->sendError($this->message, $this->status);
            }
    
            $this->message = 'success';
    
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

    /**
     * Export location listing and details
     */
    public function exportData(Request $request) {
        try {
            broadcast(new ExportFiles(
                LOCATION,
                (object)$request->all(),
                auth('api')->user()
            ));
    
            $this->message = __('message.data_exported', ['name' => LOCATION]);
    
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

    /**
     * Validate bulk validations
     */
    public function validateBulkLocations(Request $request) {
        try {
            $this->response = $this->location->getAction(
                $request,
                'validateBulkLocations'
            );
            $this->message = __('message.validated_successfully');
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

    /**
     * Insert bulk validations
     */
    public function insertBulkLocations(Request $request) {
        try {
            $this->response = $this->location->getAction(
                $request,
                'insertBulkLocations'
            );
            $this->message = __('message.created_successfully', ['name' => 'Locations']);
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

     /**
     * Delete IPSubnet
     */
    public function deleteIPSubnet(Request $request) {
        try {
            $validator = Validator::make($request->all(), [
                'Id' => ['required', Rule::exists('AddressBookIPSubnetLink', 'Id')],
            ]);
    
            if ($validator->fails()) {
                $this->message = $validator->errors()->messages();
                return $this->sendError($this->message, Response::HTTP_UNPROCESSABLE_ENTITY);
            }
    
            $this->response = $this->location->getAction($request->Id, 'deleteIPSubnet');
    
            if (!$this->response) {
                $this->message = trans('message.cannot_delete_ipsubnet');
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
            } else {
                $this->message = trans('message.ipsubnet_deleted_successfully');
            }
    
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Location hierarchy dropdown list
     */
    public function locationHierarchyDropdown(Request $req) {
        try {
            $this->response = $this->location->LocationHierarchyDropdown($req);
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    /**
     * Get Location hierarchy
     */
    public function getLocationHierarchy(Request $req) {
        try {
            $this->response = $this->location->getLocationHierarchy($req);
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
}
