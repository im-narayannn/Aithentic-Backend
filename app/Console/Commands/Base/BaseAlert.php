<?php

namespace App\Console\Commands\Base;

use App\Services\v8\Reports;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class BaseAlert
{
    /**
     * @var Reports
     */
    protected $report;

    /**
     * @var array
     */
    public $response = [];

    /**
     * @return void
     */
    public function __construct()
    {
        $this->report = new Reports();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function parse($request, $user)
    {
        try {
            $request->UserId = $user->UserId;
            $alerts = $this->report->getAction($request, "getAlertsData");
            foreach ($alerts as $val) {
                $data['Alert'] = $val->Content;
                $data['ActionedBy'] = $val->UserName;
                $data['CreatedAt'] = $val->CreatedAt;
                array_push($this->response, $data);
            }
            return $this->response;
        } catch (\Exception $e) {
            Log::error("Error Alert Export:- " . $e->getMessage());
        }
    }
}
