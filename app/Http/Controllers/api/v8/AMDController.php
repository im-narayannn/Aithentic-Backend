<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Services\v8\AMDService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AMDController extends Controller {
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
     * @var AMDService
     */
    protected $amdService;

    /**
     * This used to initialize the initial objects
     *
     */
    public function __construct(AMDService $amdService) {
        $this->amdService = $amdService;
        $this->startExecutionTime = microtime(true);
        $this->status = Response::HTTP_OK;
    }

    public function getAssetsMatchingSummary() {
        try {
            $this->response = $this->amdService->getAssetsMatchingSummary();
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

    public function getAssetsComparisonSummary() {
        try {
            $this->response = $this->amdService->getAssetsComparisonSummary();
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

    public function getAssetsMatchingUnmatchingSummary(Request $request) {
        try {
            $this->response = $this->amdService->getAssetsMatchingUnmatchingSummary($request);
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

    public function getAssetsMatchingUnmatchingDetails(Request $request) {
        try {
            $this->response = $this->amdService->getAssetsMatchingUnmatchingDetails($request);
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
}
