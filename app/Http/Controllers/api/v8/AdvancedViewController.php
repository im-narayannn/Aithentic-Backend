<?php

namespace App\Http\Controllers\api\v8;

use App\Events\v8\ExportFiles;
use App\Http\Controllers\Controller;
use App\Jobs\v8\TechnologyExportJob;
use App\Services\v8\AdvancedView;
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
            if ($request->AssetCount > EXPORT_FILE_LIMIT) {
                $this->message = __('message.export_in_progress');
                $this->response = ['DeliveryMethod' => 'email'];
                $request->merge(['isEmail' => true]);
            } else {
                $this->message = __('message.file_being_prepared');
                $this->response = ['DeliveryMethod' => 'download'];
                $request->merge(['isEmail' => false]);
            }
            TechnologyExportJob::dispatch(TECHNOLOGY_ADVANCED_VIEW, (object)$request->all(), auth('api')->user());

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
     * get tech attributes
     */
    public function getClientDynamicAttributes()
    {
        try {
            $this->response = AdvancedView::getClientDynamicAttributes();
            $this->message = __('message.product_attributes_fetched_successfully');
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
