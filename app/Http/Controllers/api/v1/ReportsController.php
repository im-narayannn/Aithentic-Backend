<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use App\Services\v1\Reports;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportsController extends Controller
{
    /**
	 * @var string
	 */
	protected $startExecutionTime;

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
	protected $status = Response::HTTP_OK;

    /**
     * @var \App\Services\v1\Reports
     */
	protected $reports;

	public function __construct()
	{
		$this->startExecutionTime = microtime(true);
		$this->reports = new Reports();
	}

	public function keyData(Request $request)
	{
		try {
			$this->response = $this->reports->getAction($request, "getKeyData");
			$this->message = __('message.fetched_successfully', ['name' => 'Key data']);
			return $this->sendResponse(
				$this->message,
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			$this->apiException($e);
		}
	}

    public function techTypesData(Request $request)
	{
		try {
			$this->response = $this->reports->getAction($request, "techTypesData");
			$this->message = __('message.fetched_successfully', ['name' => 'Tech types data']);
			return $this->sendResponse(
				$this->message,
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			$this->apiException($e);
		}
	}

    public function alertsData(Request $request)
	{
		try {
            if ($request->Export) {
                $this->response = Reports::exportAlertsData($request);
                $this->message = __('message.data_exported', ['name' => 'Alerts']);
            } else {
                $this->response = $this->reports->getAction($request, "getAlertsData");
                $this->message = __('message.fetched_successfully', ['name' => 'Alerts']);
            }
			return $this->sendResponse(
				$this->message,
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			$this->apiException($e);
		}
	}

    public function getAlertFilters(Request $request)
	{
		try {
			$this->response = Reports::getAlertFilters();
			$this->message = __('message.fetched_successfully', ['name' => 'Alert Filters']);
			return $this->sendResponse(
				$this->message,
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			$this->apiException($e);
		}
	}

    public function getModulesData(Request $request)
	{
		try {
			$this->response = $this->reports->getAction($request, "getModulesData");
			$this->message = __('message.fetched_successfully', ['name' => 'Alerts']);
			return $this->sendResponse(
				$this->message,
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			$this->apiException($e);
		}
	}

    public function getItemTechLogs(Request $request)
	{
		try {
            if ($request->Export) {
                // $this->response = Reports::exportItemTechLogs($request);
                $this->message = __('message.data_exported', ['name' => 'Item tech logs']);
            } else {
                $this->response = Reports::getItemTechLogs($request);
                $this->message = __('message.fetched_successfully', ['name' => 'Item tech logs']);
            }
			return $this->sendResponse(
				$this->message,
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			$this->apiException($e);
		}
	}

    public function getUserGridState(Request $request)
	{
		try {
            $this->response = Reports::getUserGridState($request);
            $this->message = __('message.fetched_successfully', ['name' => 'Grid state']);
			return $this->sendResponse(
				$this->message,
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			$this->apiException($e);
		}
	}

    public function saveUserGridState(Request $request)
	{
		try {
            $this->response = Reports::saveUserGridState($request);
            $this->message = __('message.updated_successfully', ['name' => 'Grid state']);
			return $this->sendResponse(
				$this->message,
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			$this->apiException($e);
		}
	}
}
