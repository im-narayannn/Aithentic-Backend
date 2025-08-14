<?php

namespace App\Http\Controllers;

use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class Controller extends BaseController {


    use AuthorizesRequests,
        DispatchesJobs,
        ValidatesRequests;

    /**
     *
     * @var object
     */
    protected $exectionTime;

    /**
     * @var string
     */
    protected $data;

    /**
     * @param $message
     * @param $status_code
     * @param string $data
     * @param string $executionTime
     * @return object
     */
    public function sendResponse($message, $status_code, $data, string $executionTime = '') {
        $this->data = !empty($data) ? $data : '';
        $this->exectionTime = !empty($executionTime) ? $executionTime : microtime(true);

        $response = [
            'status' => true,
            'execution_time' => $this->exectionTime,
            'content_size' => array_key_exists('CONTENT_LENGTH', $_SERVER) ? intval($_SERVER['CONTENT_LENGTH']) : 120,
            'status_code' => $status_code,
            'data' => $data,
            'message' => $message,
        ];

        return response()->json($response, $status_code);
    }

    /**
     * Return error response.
     * @param $error
     * @param int $status_code
     * @param string $executionTime
     * @return JsonResponse
     */
    public function sendError($error, int $status_code = 404, string $executionTime = ''): JsonResponse {
        $this->exectionTime = !empty($executionTime) ? $executionTime : microtime(true);
        if ($status_code == 422) {
            $response = [
                'status' => $status_code,
                'message' => array($error),
            ];
        } else {
            $response = [
                'status' => false,
                'execution_time' => $this->exectionTime,
                'content_size' => array_key_exists('CONTENT_LENGTH', $_SERVER) ? intval($_SERVER['CONTENT_LENGTH']) : 120,
                'status_code' => $status_code,
                'message' => $error,
            ];
        }

        return response()->json($response, $status_code);
    }

    /**
     * This used to get API response execution time.
     *
     * @param $startTime
     * @param $endTime
     * @return mixed
     */
    public function executionTime($startTime, $endTime) {
        return $endTime - $startTime;
    }

    /**
     * @return mixed
     */
    public function calculateTime() {
        return microtime(true);
    }

    /**
     * @param $e
     * @return JsonResponse
     */
    public function apiException($e, $request = null, $code = null) {
        $message = __('message.something_went_wrong_please_try_again');
        $response = ['error' => ['message' => $message]];
        $debuggingMode = config('app.debugging_mode');
        $technicalMessage = getHelperFunctions()->insertCommonLogs($e);
        if ($debuggingMode) {
            $response['error']['technicalMessage'] = $technicalMessage;
        }
    
        $isQueryException = $e instanceof QueryException;
        $isGeneralException = $e instanceof Exception;
        $hasRelevantMessage = str_contains($e->getMessage(), 'column') ||
                              str_contains($e->getMessage(), 'Duplicate entry') ||
                              str_contains($e->getMessage(), 'insert') ||
                              str_contains($e->getMessage(), 'Column');
    
        if ($isQueryException || ($isGeneralException && $hasRelevantMessage)) {
            Log::channel('database_error')->error($e->getMessage());
            $code = Response::HTTP_UNPROCESSABLE_ENTITY;
        }
    
        app('sentry')->captureException($e);
        return response()->json($response, !$code ? Response::HTTP_INTERNAL_SERVER_ERROR : $code);
    }
}
