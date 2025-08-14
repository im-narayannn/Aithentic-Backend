<?php

namespace App\Http\Controllers\api\v7;

use App\Events\v7\ExportFilesV7;
use App\Http\Controllers\Controller;
use App\Services\v7\AdvancedView;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdvancedViewController extends Controller {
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
     * This used to initialize the initial objects
     *
     */
    public function __construct() {
        $this->startExecutionTime = microtime(true);
        $this->status = Response::HTTP_OK;
    }

    public function getAddedTechListing(Request $req) {
        try {
            $this->response = AdvancedView::getContractItems((object)$req->all()); //check if current user is partner and fetch items acc to contract
            if ($this->response) {
                $this->message = __('message.tech_list_fetched_successfully');
            } else {
                $this->message = __('message.no_tech_found');
            }
            return  $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * export tech data
     */
    public function exportTechnologyAdvancedView(Request $request)
    {
        try {
            $this->message = __('message.data_exported', ['name' => 'Technology']);
            broadcast(new ExportFilesV7(TECHNOLOGY_ADVANCED_VIEW, (object)$request->all(), auth('api')->user()));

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
