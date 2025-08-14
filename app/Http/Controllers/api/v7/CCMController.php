<?php

namespace App\Http\Controllers\api\v7;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assistance;
use App\Services\v7\Assistance as ServicesAssistance;
use App\Services\v7\CCMService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CCMController extends Controller {
    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var int
     */
    protected $status= Response::HTTP_OK;

    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var string
     */
    protected $startExecutionTime;

    /**
     * @var CCMService
     */
    protected $ccmService;

    public function __construct(CCMService $cCMService) {
        $this->ccmService = $cCMService;
        $this->startExecutionTime = microtime(true);
    }

    public function services() {
        try {
            $this->response = $this->ccmService->services();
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

    public function minDate() {
        try {
            $this->response = $this->ccmService->minDate();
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

    public function accounts() {
        try {
            $this->response = $this->ccmService->accounts();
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

    public function categories(Request $req) {
        try {
            $this->response = $this->ccmService->categories($req);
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

    public function tags() {
        try {
            $this->response = $this->ccmService->tags();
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

    public function regions() {
        try {
            $this->response = $this->ccmService->regions();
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

    public function summaryMetrics(Request $req) {
        try {
            $this->response = $this->ccmService->summaryMetrics($req);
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

    public function totalCost(Request $req) {
        try {
            $this->response = $this->ccmService->totalCost($req);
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

    public function periodAndGroupBy() {
        try {
            $this->response = $this->ccmService->periodAndGroupBy();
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

    public function overallCostDistribution(Request $req) {
        try {
            $this->response = $this->ccmService->overallCostDistribution($req);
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

    public function costDistribution(Request $req) {
        try {
            $this->response = $this->ccmService->costDistribution($req);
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

    public function costBreakdown(Request $req) {
        try {
            $this->response = $this->ccmService->costBreakdown($req);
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
