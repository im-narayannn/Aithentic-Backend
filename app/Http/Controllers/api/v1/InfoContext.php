<?php

namespace App\Http\Controllers\api\v1;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\v1\Setting;
use Symfony\Component\HttpFoundation\Response;

class InfoContext extends Controller
{
    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var object
     */
    protected $settingService;

    /**
     * @var object
     */
    protected $startExecutionTime;

    /**
     * @var object
     */
    protected $endExecutionTime;

    /**
     * @var int
     */
    protected $status = Response::HTTP_OK;

    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var authUser
     */
    protected $user;


    public function __construct()
    {
        $this->settingService = new Setting;
        $this->startExecutionTime = microtime(true);
    }

    /**
     * get infoContext
     */
    public function getinfoContext(Request $request)
    {
        try {
            $this->response = $this->settingService->getAction($request , 'getinfoContext');
            if (empty($this->response)) {
                $this->status = Response::HTTP_NOT_FOUND;
                $this->message = __('message.not_found' , ['name' => $request->get('PageName')]);
            }
            else{
                $this->message = __('message.fetched_successfully' , ['name' => $request->get('PageName')]);
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Throwable $th) {
            return $this->apiException($th);
        }
    }
    //get info context updated
    public function getinfoContextUpdated(Request $request)
    {
        try {
            $this->response = $this->settingService->getAction($request , 'getinfoContextUpdated');
            if (empty($this->response)) {
                $this->status = Response::HTTP_NOT_FOUND;
                $this->message = __('message.not_found', ['name' => 'Info Context']);
            }
            else{
                $this->message = __('message.fetched_successfully' , ['name' => 'Info Context']);
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Throwable $th) {
            return $this->apiException($th);
        }
    }
}
