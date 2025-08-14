<?php

namespace App\Http\Controllers\api\v8;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\v8\SubscriptionConnectors;
use App\Http\Requests\AlertRequest;
use App\Http\Requests\SIPAsset;
use App\Http\Requests\OpenRequest;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionConnectorsController extends Controller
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
     * @var \App\Services\v8\SubscriptionConnectors
     */
    protected $subscriptionConnectors;

    protected const VALIDATION_REQUIRED_STRING = 'required|string';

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

    public function createNewConnection(Request $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('createNewConnection', $req);
            if ($this->response === ALREADY_EXIST) {
                return $this->sendError(
                    __('message.please_create_the_existing_connection_first'),
                    Response::HTTP_INTERNAL_SERVER_ERROR,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }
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
        } catch (\Exception $e) {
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
        } catch (\Exception $e) {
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

    public function createSubscriptionAssets(SIPAsset $req)
    {
        try {
            $this->response = $this->subscriptionConnectors->getAction('createSubscriptionAssets', $req);
            $this->endExecutionTime = $this->calculateTime();
            $this->message = __('message.created_successfully', ['name' => 'Assets']);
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

    public function getUsers(OpenRequest $req)
    {
        $req->validate([
            'clientId' => self::VALIDATION_REQUIRED_STRING,
        ]);
        try {
            $this->response = $this->subscriptionConnectors->getAction('getUsers', $req);
            $this->endExecutionTime = $this->calculateTime();
            $this->message = __('message.fetched_successfully', ['name' => 'Users']);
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

    public function getSchedulerInfo(OpenRequest $req)
    {
        $req->validate([
            'clientId' => self::VALIDATION_REQUIRED_STRING
        ]);
        try {
            $this->response = $this->subscriptionConnectors->getAction('getSchedulerInfo', $req);
            $this->endExecutionTime = $this->calculateTime();
            $this->message = __('message.fetched_successfully', ['name' => 'Scheduler Info']);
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

    public function getConnectorDetails(Request $req)
    {
        $req->validate([
            'connectorName' => self::VALIDATION_REQUIRED_STRING
        ]);
        try {
            $this->response = $this->subscriptionConnectors->getConnectorDetails($req);
            $this->message = __('message.fetched_successfully', ['name' => 'Connector Details']);
            return $this->sendResponse(
                message: $this->message,
                status_code: Response::HTTP_OK,
                data: $this->response,
                executionTime: $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
}
