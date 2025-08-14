<?php

namespace App\Http\Controllers\api\v7;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\v7\ConnectorReport;
use Symfony\Component\HttpFoundation\Response;

class ConnectorReportController extends Controller {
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
     * @var array $items
     */
    protected $items;

    /**
     * @var string
     */
    protected $user;

    /**
     * @var string
     */
    protected $status;

    /**
     * @var \App\Services\v7\ConnectorReport
     */
    protected $connectorReport;

    /**
     * This used to initialize the initial objects
     *
     */
    public function __construct() {
        $this->startExecutionTime = microtime(true);
        $this->status = Response::HTTP_OK;
        $this->connectorReport = new ConnectorReport; //NOSONAR
    }

    /**
     * Retrieve and return the subscription connectors brand report.
     *
     * @param \Illuminate\Http\Request $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function brandReport(Request $req) {
        try {
            $this->response = $this->connectorReport->getAction('brandReport', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors product report.
     *
     * @param \Illuminate\Http\Request $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function productReport(Request $req) {
        try {
            $this->response = $this->connectorReport->getAction('productReport', $req);
            $this->response = array_merge(
                ['report' => $this->response],
                ['nonCreatedProducts' => $this->connectorReport->getAction(
                    'getNotCreatedM365Products',
                    $req
                )]
            );
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors user report.
     *
     * @param \Illuminate\Http\Request $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function userReport(Request $req) {
        try {
            $this->response = $this->connectorReport->getAction('userReport', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors info.
     *
     * @param \Illuminate\Http\Request $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function getSubscriptionInfo(Request $req) {
        try {
            $this->response = $this->connectorReport->getAction('getSubscriptionInfo', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors product info.
     *
     * @param \Illuminate\Http\Request $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function getSubscriptionProductInfo(Request $req) {
        try {
            $this->response = $this->connectorReport->getAction('getSubscriptionProductInfo', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors users info.
     *
     * @param \Illuminate\Http\Request $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function getSubscriptionUserInfo(Request $req) {
        try {
            $this->response = $this->connectorReport->getAction('getSubscriptionUserInfo', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getAssetList(Request $req) {
        try {
            $this->response = $this->connectorReport->getAction('getAssetList', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Assets List']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getTaniumReport(Request $req) {
        try {
            $this->response = $this->connectorReport->getAction('getTaniumReport', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Assets List']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
}
