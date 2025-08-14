<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Jobs\v8\StressDashboardExportJob;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Log;

class StressDashboardController extends Controller
{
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
    public function __construct()
    {
        $this->startExecutionTime = microtime(true);
        $this->status = Response::HTTP_OK;
    }


    public function exportDailyDetailedStressReport(Request $request)
    {
        try {
            $this->message = __('message.data_exported', ['name' => 'Stress Dashboard']);

            $this->message = __('message.export_in_progress');
            $this->response = ['DeliveryMethod' => 'email'];
            $request->merge(['isEmail' => true]);

            StressDashboardExportJob::dispatch((object) $request->all(), auth('api')->user());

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
