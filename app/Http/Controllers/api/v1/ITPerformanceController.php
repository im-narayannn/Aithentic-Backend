<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use App\Services\v1\ITPerformance;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ITPerformanceController extends Controller
{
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
     * @var \App\Services\v1\ITPerformance
     */
    protected $itPerformance;

    /**
     * This used to initialize the initial objects
     *
     */
    public function __construct()
    {
        $this->startExecutionTime = microtime(true);
        $this->status = Response::HTTP_OK;
        $this->itPerformance = new ITPerformance;
    }

    /**
     * Get IT Performance data.
     *
     * This function retrieves IT Performance data based on the provided request parameters.
     *
     * @param Request $request The HTTP request object containing parameters for the data retrieval.
     * @return JsonResponse The JSON response containing the IT Performance data.
     */
    public function getITPerformanceData(Request $request) 
    {
        try {
            $this->response = $this->itPerformance->getITPerformanceData($request);
            $this->message = __('message.fetched_successfully', ['name' => 'IT Performance']);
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
     * Export IT Performance sheet data.
     *
     * This function exports IT Performance sheet data based on the provided request parameters,
     * which specify the type of report to export.
     *
     * @param Request $request The HTTP request object containing export parameters.
     * @return JsonResponse The JSON response indicating the status of the export operation.
     */
    public function exportITSheetData(Request $request) 
    {
        try {
            $this->response = [];
            $this->message = '';
            switch ($request) {
                case ($request->PartnerReport):
                    $this->response = $this->itPerformance->exportPerformanceData($request);
                    $this->status = $this->response['status'];
                    $this->message = $this->status === Response::HTTP_UNPROCESSABLE_ENTITY ? __('message.insufficient_data_exported', ['name' => 'IT Performance']) : __('message.download_soon', ['name' => 'Investment by Partners']);
                    break;
                    
                case ($request->AgingAnalytics):
                    $this->response = $this->itPerformance->exportAgingAnalyticsSheets($request);
                    $this->status = $this->response['status'];
                    $this->message = $this->status === Response::HTTP_UNPROCESSABLE_ENTITY ? __('message.insufficient_data_exported', ['name' => 'IT Performance']) : __('message.download_soon', ['name' => 'Aging Analytics']);
                    break;
                case ($request->AssetReport):
                    $this->response = $this->itPerformance->exportSpendForecasts($request);
                    $this->status = $this->response['status'];
                    $this->message = $this->status === Response::HTTP_UNPROCESSABLE_ENTITY ? __('message.insufficient_data_exported', ['name' => 'IT Performance']) : __('message.download_soon', ['name' => 'Spend Forecasts']);
                    break;
                case ($request->DownloadZipReport):
                    $this->response = $this->itPerformance->exportITPerformanceZipReports($request);
                    $this->status = $this->response['status'];
                    $this->message = $this->status === Response::HTTP_UNPROCESSABLE_ENTITY ? __('message.insufficient_data_exported', ['name' => 'IT Performance']) : __('message.download_soon', ['name' => 'IT Performance Zip Reports']);
                    break;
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
