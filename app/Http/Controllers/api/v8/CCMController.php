<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Services\v8\CCMService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Validator;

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

    public function minDate(Request $req) {
        try {
            $this->response = $this->ccmService->minDate($req);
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

    public function accounts(Request $req) {
        try {
            $this->response = $this->ccmService->accounts($req);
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

    public function tags(Request $req) {
        try {
            $this->response = $this->ccmService->tags($req);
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

    public function regions(Request $req) {
        try {
            $this->response = $this->ccmService->regions($req);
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

    public function dropDowns(Request $req) {
        try {
            $this->response = $this->ccmService->dropDowns($req);
            $this->message = __('message.fetched_successfully', ['name' => 'DropDowns']);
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

    public function scannedOn(Request $req) {
        try {
            $this->response = $this->ccmService->scannedOn($req);
            $this->message = __('message.fetched_successfully', ['name' => 'ScannedOn']);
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

    public function monitoringCardsData(Request $req) {
        try {
            $this->response = $this->ccmService->monitoringCardsData($req);
            $this->message = __('message.fetched_successfully', ['name' => 'MonitoringCardsData']);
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

    public function ccmData(Request $req) {
        try {
            $this->response = $this->ccmService->ccmData($req);
            $this->message = __('message.fetched_successfully', ['name' => 'CCM Data']);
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

    public function ccmMetaData(Request $req) {
        try {
            $this->response = $this->ccmService->ccmMetaData($req);
            $this->message = __('message.fetched_successfully', ['name' => 'ccm Meta Data']);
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

    public function ccmSubModuleTitle(Request $req) {
        try {
            $this->response = $this->ccmService->ccmSubModuleTitle($req);
            $this->message = __('message.fetched_successfully', ['name' => 'CCM Sub Module Title']);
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

    public function getPlatforms(Request $req) {
        try {
            $this->response = $this->ccmService->getPlatforms($req);
            $this->message = __('message.fetched_successfully', ['name' => 'Platforms']);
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
