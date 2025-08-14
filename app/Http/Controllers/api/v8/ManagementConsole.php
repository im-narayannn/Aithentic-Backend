<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Http\Requests\DateValidationRequest;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Services\v8\ManagementConsole as Console;

class ManagementConsole extends Controller
{
    /**
     * @var object $user
     */
    protected $user;

    /**
     * @var time $startExecutionTime
     */
    protected $startExecutionTime;

    /**
     * @var object $management
     */
    protected $management;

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
     * initializing services and variables
     */
    public function __construct()
    {
        $this->management = new Console();
        $this->startExecutionTime = microtime(true);
        $this->user = auth('api')->user();
    }

    /**
     *  This used to fetch current qurater for logged in user
     */
    public function getCurrentQuarter(Request $request) {
        try {
            $this->message = trans('message.fetched_successfully', ['name' => 'Data']);
            $this->response =  $this->management->getAction($request, "getCurrentQuarter");
            if (!$this->response) {
                $this->message= trans('message.no_data_found');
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
     *  This used to fetch data for renewals overview
     */
    public function renewalsOverview(DateValidationRequest $request) {
        try {
            $this->message = trans('message.fetched_successfully', ['name' => 'Data']);
            $this->response =  $this->management->getAction($request, "renewalsOverview");
            if (!$this->response) {
                $this->message = trans('message.something_went_wrong_please_try_again');
                return $this->sendError($this->message, $this->status);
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
     *  This used to fetch data for budget overview
     */
    public function getBudgetOverview(DateValidationRequest $request) {
        try {
            $this->message = trans('message.fetched_successfully', ['name' => 'Data']);
            $this->response =  $this->management->getAction($request, "getBudgetOverview");
            if (!$this->response) {
                $this->message = trans('message.something_went_wrong_please_try_again');
                return $this->sendError($this->message, $this->status);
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

    public function getTechListing(Request $request) {
        try {
            $this->response =  $this->management->getAction($request, "getTechListing");
            if ($this->response) {
                $this->message = __('message.tech_list_fetched_successfully');
            } else {
                $this->message = __('message.no_tech_found');
            }
            return  $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function subscriptionOverview(DateValidationRequest $request) {
        try {
            $this->response =  $this->management->getAction($request, "subscriptionOverview");
            if ($this->response) {
                $this->message = __('message.tech_list_fetched_successfully');
            } else {
                $this->message = __('message.no_tech_found');
            }
            return  $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * This function retrieves data for the start and end dates of technology contracts dates.
     */
    public function getContractAndLicense(DateValidationRequest $request)
    {
        try {
            $this->message = trans('message.fetched_successfully', ['name' => 'Contracts and Licenses data']);
            $this->response =  $this->management->getAction($request, "getContractAndLicense");
            if (!$this->response) {
                $this->message = trans('message.something_went_wrong_please_try_again');
                return $this->sendError($this->message, $this->status);
            }
            return [
                'status' => $this->status,
                "message" => $this->message,
                "totalCost" => $this->response['totalCost'],
                "data" => $this->response['data'],
                'execution_time' => $this->executionTime($this->startExecutionTime, $this->calculateTime())
            ];
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * This function retrieves dropdown data for contract and license.
     */
    public function getContractAndLicenseDropdown(DateValidationRequest $request)
    {
        try {
            $this->message = trans('message.fetched_successfully', ['name' => 'Contracts and Licenses dropdown']);
            $this->response =  $this->management->getAction($request, "getContractAndLicenseDropdown");
            if (!$this->response) {
                $this->message = trans('message.something_went_wrong_please_try_again');
                return $this->sendError($this->message, $this->status);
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
}
