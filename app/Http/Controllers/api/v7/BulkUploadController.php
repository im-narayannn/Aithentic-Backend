<?php

namespace App\Http\Controllers\api\v7;

use App\Http\Controllers\Controller;
use App\Services\v7\BulkUploadService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BulkUploadController extends Controller {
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

    /**
     * Handles the template download process.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  Technology  $technology
     * @return \Illuminate\Http\JsonResponse
     */
    public function downloadTemplate(Request $request) {
        try {
            $bulkUploadService = new BulkUploadService;
            $this->response = $bulkUploadService->downloadTemplate($request);
            $this->status = $this->response['status'];
            $this->message = $this->status === Response::HTTP_UNPROCESSABLE_ENTITY ?
                __('message.something_went_wrong_please_try_again') :
                __('message.template_downloaded');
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
     * Handle the multipart file upload to S3 for different modules.
     */
    public function upload(Request $request, $module) {
        try {
            $bulkUploadService = new BulkUploadService;
            $this->response = $bulkUploadService->upload($request, $module);
            $this->status = $this->response['status'];
            $this->message = $this->status === Response::HTTP_UNPROCESSABLE_ENTITY ?
                __('message.something_went_wrong_please_try_again') :
                __('message.file_uploaded_successfully');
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
