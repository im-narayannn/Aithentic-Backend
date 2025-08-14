<?php

namespace App\Console\Commands\Base;

use App\Services\v8\Reports;
use Illuminate\Support\Facades\Log;

class BaseItemTechLog {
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
    public function __construct(Reports $report) {
        $this->report = $report;
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function parse($request, $user) {
        try {
            $request->UserId = $user->UserId;
            $itemTechLogsdata = $this->report->getItemTechLogs($request);
            foreach ($itemTechLogsdata as $val) {
                foreach ($request->columnModel as $key) {
                    $data[$key] = $val->{$key};
                }
                array_push($this->response, $data);
            }
            return $this->response;
        } catch (\Exception $e) {
            Log::error("Error Alert Export:- " . $e->getMessage());
        }
    }
}
