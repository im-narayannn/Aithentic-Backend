<?php
namespace Aithentic\Dashboard\Http\Controllers\api\v1;

use Aithentic\Dashboard\Services\v1\Dashboard;
use App\Http\Controllers\Controller;
use App\Models\Clients\ClientRole;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DashboardController extends Controller
{
    /**
     * @var object
     */
    protected $response;


    /**
     * @var bool
     */
    protected $all= false;

    /**
     * @var object
     */
    protected $startExecutionTime;

    /**
     * @var object
     */
    protected $endExecutionTime;



    public function __construct()
    {
        $this->dashboardService = new Dashboard;
        $this->startExecutionTime = microtime(true);
    }

    public function index(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'all',
                [
                    'clientRole' => $req->ClientRole,
                    'chartName' => $req->ChartName
                ]);
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    /**
     * Technology group chart
     */
    public function techGroup(Request $req)
    {
        try {
            $this->response = ($req->ClientRole == ClientRole::ENDUSER) ?
                $this->dashboardService->requestAction(
                    'techGroup',
                    ['clientId' => auth('api')->user()->userClientLink->ClientId]
                ) :
                $this->dashboardService->requestAction(
                    'techGroupPartners',
                    ['clientId' => auth('api')->user()->userClientLink->ClientId,'clientRole' => $req->ClientRole]
                );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Technology group chart
     */
    public function techTypes(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techTypes',
                ['request' => $req, 'clientId' => auth('api')->user()->userClientLink->ClientId]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Fetch all the tech types location
     */
    public function techTypesLocation(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction('techTypesLocation', [
                'request' => $req
            ]);
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Shared technology chart
     */
    public function sharedTech(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'sharedTech',
                [
                    'clientId' => auth('api')->user()->userClientLink->ClientId,
                    'userId' => auth('api')->user()->UserId
                ]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Shared technology chart
     */
    public function sharedTechMsg(Request $req)
    {
        try {
            $this->response = ($req->Type == 'Message') ? $this->dashboardService->requestAction(
                'sharedMsgDrillDown',
                [
                'request' => $req
                ]
            ) :  $this->dashboardService->requestAction(
                'sharedTechDrillDown',
                [
                    'request' => $req
                ]
            ) ;
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Tech Aging Chart
     */
    public function techAging(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techAging',
                [
                'request' => $req,
                'clientId' => auth('api')->user()->userClientLink->ClientId
                ]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Tech Aging manufacturer drill down
     */
    public function techAgingManufacturer(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techAgingManufacturer',
                [
                'request' => $req
                ]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Tech Aging manufacturer orders drill down
     */
    public function techAgingManufacturerOrders(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techAgingManufacturerOrders',
                [
                    'request' => $req
                ]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * forecast Spend chart
     */
    public function techForecastSpend(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techForecastSpend',
                ['clientId' => auth('api')->user()->userClientLink->ClientId]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * forecast spend chart manufacturer drilldown
     */
    public function techForecastSpendManufacturer(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techForecastSpendManufacturer',
                [
                'request' => $req,
                'clientId'=> auth('api')->user()->userClientLink->ClientId
                ]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * forecast spend chart model drilldown
     */
    public function techForecastSpendModel(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techForecastSpendModel',
                [
                    'request' => $req,
                    'clientId' => auth('api')->user()->userClientLink->ClientId
                ]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * auto renew forecast
     */
    public function techAutoRenewForecast(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techAutoRenewForecast',
                [
                     'request' => $req,
                     'clientId' => auth('api')->user()->userClientLink->ClientId
                ]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * auto renew forecast spend chart manufacturer drilldown
     */
    public function techAutoRenewForecastManufacturer(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techAutoRenewForecastManufacturer',
                [
                    'request' => $req,
                    'clientId' => auth('api')->user()->userClientLink->ClientId
                ]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * forecast spend chart model drilldown
     */
    public function techAutoRenewForecastModel(Request $req)
    {
        try {
            $this->response = $this->dashboardService->requestAction(
                'techAutoRenewForecastModel',
                [
                    'request' => $req,
                    'clientId' => auth('api')->user()->userClientLink->ClientId
                ]
            );
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Chart']),
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // /**
    //  * Technology group chart manufacture
    //  */
    // public function techGroupManufacture() {
    //     try {
    //         $res = $this->dashboardService->techGroupManufacture();
    //         return response()->json(
    //             ['data' => $res, 'message' => __('message.fetched_successfully', ['name' => 'Chart'])],
    //             Response::HTTP_OK
    //         );
    //     } catch (\Exception $e) {
    //         //app('sentry')->captureException($e);
    //         return response()->json(
    //             ['error' => ['message' => $e->getMessage()]],
    //             Response::HTTP_INTERNAL_SERVER_ERROR
    //         );
    //     }
    // }
}
