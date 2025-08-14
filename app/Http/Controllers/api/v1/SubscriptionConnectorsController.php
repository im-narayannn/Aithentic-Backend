<?php

namespace App\Http\Controllers\api\v1;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\v1\SubscriptionConnectors;
use App\Http\Requests\AlertRequest;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionConnectorsController extends Controller {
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
     * @var \App\Services\SubscriptionConnectors
     */
    protected $subscriptionConnectors;

    /**
     * This used to initialize the initial objects
     *
     */
    public function __construct()
    {
        $this->startExecutionTime = microtime(true);
        $this->status = Response::HTTP_OK;
        $this->subscriptionConnectors = new SubscriptionConnectors;
    }

    public function productList(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('productList', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'List']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function productDetails(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('productDetails', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Product']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function createTechForM365(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('createTechForM365', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.created_successfully', ['name' => 'Technology']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function checkAssetConnected(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('checkAssetConnected', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Asset']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors brand report.
     *
     * @param \Illuminate\Http\Request $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function brandReport(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('brandReport', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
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
    public function productReport(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('productReport', $req);
            $this->response = array_merge(
                    ['report' => $this->response],
                    ['nonCreatedProducts' => $this->subscriptionConnectors
                                                        ->getAction('getNotCreatedM365Products', $req)]);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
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
    public function userReport(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('userReport', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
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
    public function getSubscriptionInfo(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('getSubscriptionInfo', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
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
    public function getSubscriptionProductInfo(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('getSubscriptionProductInfo', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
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
    public function getSubscriptionUserInfo(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('getSubscriptionUserInfo', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getAssetList(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('getAssetList', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Assets List']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    public function createNewConnection(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('createNewConnection', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.created_successfully', ['name' => 'Connection']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    public function updateNewConnection(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('updateNewConnection', $req);
            $this->endExecutionTime = $this->calculateTime();
            $this->message = __('message.updated_successfully', ['name' => 'Connection']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        }catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    public function connectorAlerts(AlertRequest $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('connectorAlerts', $req);
            $this->endExecutionTime = $this->calculateTime();
            $this->message = __('message.fetched_successfully', ['name' => 'Alerts']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        }catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    public function connectorStatus(AlertRequest $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('connectorStatus', $req);
            $this->endExecutionTime = $this->calculateTime();
            $this->message = __('message.fetched_successfully', ['name' => 'Status']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
}
