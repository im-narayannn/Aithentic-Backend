<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assistance;
use App\Services\v8\Assistance as ServicesAssistance;
use Symfony\Component\HttpFoundation\Response;

class AssistanceController extends Controller
{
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
     * @var ServicesAssistance
     */
    protected $assistanceService;

    /**
     * @var string
     */
    protected $startExecutionTime;

    /**
     * Assistance Service constructor
     */
    public function __construct()
    {
        $this->assistanceService = new ServicesAssistance;
        $this->startExecutionTime = microtime(true);
    }

    /**
     * This used to create new assistance.
     *
     * @param Assistance $req
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function create(Assistance $req)
    {
        try {
            $this->response = $this->assistanceService->create($req);
            $this->status = (!$this->response) ? Response::HTTP_UNPROCESSABLE_ENTITY : $this->status;
            $this->message = (!$this->response) ? __('message.something_went_wrong_please_try_again') :
                __('message.enquiry_success');
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }
}
