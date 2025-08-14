<?php

namespace App\Http\Controllers\api\v7;

use App\Events\v7\ExportFilesV7;
use App\Http\Controllers\Controller;
use App\Services\v7\SoftwareMonitorService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;
use Symfony\Component\HttpFoundation\Response;

class SoftwareMonitorController extends Controller {
    /**
     * @var object
     */
    protected $startExecutionTime;

    /**
     * @var object
     */
    protected $endExecutionTime;

    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var string
     */
    protected $status;

    /**
     * @var SoftwareMonitorService
     */
    protected $softwareMonitorService;

    /**
     * This used to initialize the initial objects
     *
     */
    public function __construct(SoftwareMonitorService $softwareMonitorService) {
        $this->softwareMonitorService = $softwareMonitorService;
        $this->startExecutionTime = microtime(true);
        $this->status = Response::HTTP_OK;
    }

    public function getCveReporting(Request $request) {
        try {
            $this->response = $this->softwareMonitorService->getCveReporting($request);
            $this->message = __('message.fetched_successfully', ['name' => 'Data']);
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getInstalledDevices(Request $request) {
        try {
            $this->response = $this->softwareMonitorService->getInstalledDevices($request);
            $this->message = __('message.fetched_successfully', ['name' => 'Data']);
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getLicenseOverused() {
        try {
            $this->response = $this->softwareMonitorService->getLicenseUsage('overused');
            $this->message = __('message.fetched_successfully', ['name' => 'Data']);
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getLicenseUnderused() {
        try {
            $this->response = $this->softwareMonitorService->getLicenseUsage('underused');
            $this->message = __('message.fetched_successfully', ['name' => 'Data']);
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getSofwareObsolescence(Request $request) {
        try {
            $this->response = $this->softwareMonitorService->getSofwareObsolescence($request);
            $this->message = __('message.fetched_successfully', ['name' => 'Data']);
            return  $this->sendResponse(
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
            $this->response =  $this->softwareMonitorService->getTechListing($request);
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
     * export tech data
     */
    public function exportSofwareMonitorChart(Request $request)
    {
        try {
            $user = auth('api')->user();
            $request->merge([
                'Export' => true,
                'ExportType' => Excel::XLSX,
                'ClientId'   => $user->userClientLink->ClientId,
                'UserId'     => $user->UserId,
            ]);
            $this->message = __('message.data_exported', ['name' => 'Software Monitor Chart']);
            broadcast(new ExportFilesV7($request->Module, (object)$request->all(), auth('api')->user()));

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
