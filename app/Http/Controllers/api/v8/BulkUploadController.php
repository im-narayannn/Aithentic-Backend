<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Http\Requests\InitiateUploadRequest;
use App\Services\v8\BulkUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Log, Validator};
use Symfony\Component\HttpFoundation\Response;
use Throwable;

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
     * @var BulkUploadService
     */
    private $bulkUploadService;

    // Validation rule constants
    private const REQUIRED_STRING = 'required|string';
    private const REQUIRED_INTEGER_MIN_ONE = 'required|integer|min:1';

    // Status/message constants
    private const UPLOAD_COMPLETED = 'Upload completed';

    public function __construct(BulkUploadService $bulkUploadService) {
        $this->startExecutionTime = microtime(true);
        $this->status = Response::HTTP_OK;
        $this->bulkUploadService = $bulkUploadService;
    }

    public function downloadTemplate() {
        try {
            Log::channel(BULK_FILE_UPLOAD)->info("downloadTemplate called");
            // Instead, we should extract the necessary parameters and pass them.
            // the service should not depend on the request object.
            $this->response = $this->bulkUploadService->downloadTemplate();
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
            Log::channel(BULK_FILE_UPLOAD)->error("downloadTemplate failed", ['error' => $e->getMessage()]);
            return $this->apiException($e);
        }
    }

    public function initiate(InitiateUploadRequest $request)
    {
        Log::channel(BULK_FILE_UPLOAD)->info("initiate called", $request->all());

        try {
            $forcefullyUpload = $request->boolean('forcefully_upload', false);

            $this->response = $this->bulkUploadService->initiateUpload(
                $request->file_name,
                $request->file_size,
                $forcefullyUpload
            );

            if ($this->response['status'] === Response::HTTP_OK) {
                return $this->sendResponse(
                    $this->message,
                    $this->response['status'],
                    $this->response,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }

            return $this->sendError(
                $this->response['error'],
                $this->response['status'],
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );

        } catch (\Exception $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("initiate failed", ['error' => $e->getMessage()]);
            return $this->apiException($e);
        }
    }

    public function simpleUpload(Request $request)
    {
        Log::channel(BULK_FILE_UPLOAD)->info("simpleUpload called", $request->all());

        $validator = Validator::make($request->all(), [
            'file_id' => self::REQUIRED_STRING,
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $response = null;

        if ($validator->fails()) {
            $response = response()->json(['errors' => $validator->errors()], 422);
        } else {
            try {
                $this->response = $this->bulkUploadService->simpleUpload($request->file_id, $request->file);

                if ($this->response['status'] === Response::HTTP_OK) {
                    $response = $this->sendResponse(
                        Self::UPLOAD_COMPLETED,
                        $this->response['status'],
                        $this->response,
                        $this->executionTime($this->startExecutionTime, $this->calculateTime())
                    );
                } else {
                    $response = $this->sendError(
                        $this->response['error'],
                        $this->response['status'],
                        $this->executionTime($this->startExecutionTime, $this->calculateTime())
                    );
                }

            } catch (\Throwable $e) {
                Log::channel(BULK_FILE_UPLOAD)->error("simpleUpload failed", ['error' => $e->getMessage()]);
                $response = $this->apiException($e);
            }
        }

        return $response;
    }

    public function uploadChunk(Request $request)
    {
        Log::channel(BULK_FILE_UPLOAD)->info("uploadChunk called", $request->all());
        $this->startExecutionTime = microtime(true);

        $validator = Validator::make($request->all(), [
            'file_id' => self::REQUIRED_STRING,
            'chunk' => ['required', 'file', 'max:5120'],
            'chunk_number' => self::REQUIRED_INTEGER_MIN_ONE,
            'total_chunks' => self::REQUIRED_INTEGER_MIN_ONE,
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        try {
            $result = $this->bulkUploadService->uploadChunk(
                $request->file_id,
                $request->file('chunk'),
                $request->chunk_number,
                $request->total_chunks
            );

            return $this->sendResponse(
                'Chunk uploaded successfully',
                200,
                $result,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );

        } catch (\Throwable $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("uploadChunk failed", ['error' => $e->getMessage()]);
            return $this->apiException($e);
        }
    }

    public function complete(Request $request)
    {
        Log::channel(BULK_FILE_UPLOAD)->info("complete called", $request->all());
        $this->startExecutionTime = microtime(true);

        $validator = Validator::make($request->all(), [
            'file_id' => self::REQUIRED_STRING,
            'parts' => 'required|array',
            'parts.*.ETag' => self::REQUIRED_STRING,
            'parts.*.PartNumber' => self::REQUIRED_INTEGER_MIN_ONE,
        ]);

        if ($validator->fails()) {
            $response = response()->json(['errors' => $validator->errors()], 422);
        }

        try {
            $this->response = $this->bulkUploadService->completeUpload($request->file_id, $request->parts);

            if ($this->response['status'] === Response::HTTP_OK) {
                $response = $this->sendResponse(
                    Self::UPLOAD_COMPLETED,
                    $this->response['status'],
                    $this->response,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            } else {
                $response = $this->sendError(
                    $this->response['error'],
                    $this->response['status'],
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }

        } catch (\Throwable $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("complete failed", ['error' => $e->getMessage()]);
            return $this->apiException($e);
        }

        return $response;
    }

    public function cancel(Request $request)
    {
        Log::channel(BULK_FILE_UPLOAD)->info("cancel called", $request->all());
        $this->startExecutionTime = microtime(true);

        $validator = Validator::make($request->all(), [
            'file_id' => self::REQUIRED_STRING,
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        try {
            $this->bulkUploadService->cancelUpload($request->file_id);

            return $this->sendResponse(
                'Upload cancelled',
                200,
                ['message' => 'Upload cancelled'],
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );

        } catch (\Throwable $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("cancel failed", ['error' => $e->getMessage()]);
            return $this->apiException($e);
        }
    }

    public function getRecordsViaTechGroupImport(Request $request)
    {
        Log::channel(BULK_FILE_UPLOAD)->info("Bulk upload tech type and tech group listing API called", $request->all());

        $this->startExecutionTime = microtime(true);
        $executionTime = null;
        $response = null;

        $validator = Validator::make($request->all(), [
            'file_id' => self::REQUIRED_STRING,
        ]);

        if ($validator->fails()) {
            $response = $this->sendError(
                $validator->errors(),
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } else {
            try {
                $serviceResponse = $this->bulkUploadService->getRecordsToImportViaTechGroup($request->all());
                $executionTime = $this->executionTime($this->startExecutionTime, $this->calculateTime());

                if ($serviceResponse['status'] !== Response::HTTP_OK) {
                    $response = $this->sendError(
                        $serviceResponse['error'],
                        $serviceResponse['status'],
                        $executionTime
                    );
                } else {

                    Log::channel(BULK_FILE_UPLOAD)->info("befor adding file name");
                    $data = $serviceResponse['data']->toArray();
                    $data['file_name'] = $serviceResponse['file_name'];
                    Log::channel(BULK_FILE_UPLOAD)->info("after adding file name");

                    $response = $this->sendResponse(
                        'Data loaded successfully',
                        Response::HTTP_OK,
                        $data,
                        $executionTime
                    );
                }
            } catch (\Throwable $e) {
                Log::channel(BULK_FILE_UPLOAD)->error("Bulk upload tech group import failed", ['error' => $e->getMessage()]);
                $response = $this->apiException($e);
            }
        }

        return $response;
    }


    public function getValidationSummary(Request $request){
        try {
            $response = $this->bulkUploadService->getValidationSummary($request);
            return $this->sendResponse(
                'Data loaded successfully',
                Response::HTTP_OK,
                $response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Throwable $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("getValidationSummary failed", ['error' => $e->getMessage()]);
            return $this->apiException($e);
        }
    }

    public function discard($file_id)
    {
        Log::channel(BULK_FILE_UPLOAD)->info("Discard Api called", ['FileId' => $file_id]);
        $this->startExecutionTime = microtime(true);

        try {
            $this->bulkUploadService->discard($file_id);

            return $this->sendResponse(
                '',
                200,
                ['message' => 'File upload discarded successfully'],
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );

        } catch (\Throwable $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("Discard Failed", ['error' => $e->getMessage()]);
            return $this->apiException($e);
        }
    }

    public function getValidationResultsList(Request $request)
    {
        Log::channel(BULK_FILE_UPLOAD)->info("Validation Results API called", ['payload' => $request->all()]);
        $this->startExecutionTime = microtime(true);

        try {
            $validated = $request->validate([
                'file_id' => 'required',
                'TechTypesId' => self::REQUIRED_INTEGER_MIN_ONE,
                'TechGroupId' => self::REQUIRED_INTEGER_MIN_ONE,

            ]);

            $results = $this->bulkUploadService->getValidationResults($validated['file_id'], $validated['TechTypesId'], $validated['TechGroupId']);

            return $this->sendResponse(
                'Validation results fetched successfully',
                200,
                $results,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );

        } catch (\Throwable $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("Validation Results Fetch Failed", ['error' => $e->getMessage()]);
            return $this->apiException($e);
        }
    }

    public function validateUpload(Request $request)
    {
        $this->startExecutionTime = microtime(true);

        try {
            $results = $this->bulkUploadService->validateUpload($request);

            return $this->sendResponse(
                'Validation completed successfully',
                Response::HTTP_OK,
                $results,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );

        } catch (\Throwable $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("Validation Failed", ['error' => $e->getMessage()]);
            return $this->apiException($e);
        }
    }

}
