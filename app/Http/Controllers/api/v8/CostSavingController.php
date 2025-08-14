<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Services\v8\CostSaving;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Http\Requests\CostSavingRequest;

class CostSavingController extends Controller
{
    /**
     * @var object
     */
    private $startExecutionTime;

    /**
     * @var object
     */
    private $endExecutionTime;

    /**
     * @var array
     */
    private $response;

    /**
     * @var string
     */
    private $message;

    /**
     * @var object
     */
    private $costSavingService;

    /**
     * This used to initialize the initial objects
     *
     */
    public function __construct(CostSaving $costSavingService)
    {
        $this->startExecutionTime = microtime(true);
        $this->costSavingService = $costSavingService;
    }

    public function getSubscriptionDropDownItems(CostSavingRequest $req)
    {
        try {
            $this->response = $this->costSavingService->getSubscriptionDropDownItems($req);
            $this->endExecutionTime = $this->calculateTime();
            $this->message = __('message.fetched_successfully', ['name' => 'Subscription DropDown']);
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

    public function getOverSpendAnalysis(CostSavingRequest $req)
    {
        try {
            $this->response = $this->costSavingService->getOverSpendAnalysis($req);
            $this->endExecutionTime = $this->calculateTime();
            $this->message = __('message.fetched_successfully', ['name' => 'Over Spend Analysis']);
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

    public function getCostSavingMonitoringCards(CostSavingRequest $req)
    {
        try {
            $this->response = $this->costSavingService->getCostSavingMonitoringCards($req);
            $this->endExecutionTime = $this->calculateTime();
            $this->message = __('message.fetched_successfully', ['name' => 'Cost Saving Monitoring Cards']);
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
