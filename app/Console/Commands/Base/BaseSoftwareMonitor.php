<?php

namespace App\Console\Commands\Base;

use App\Services\v8\SoftwareMonitorService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class BaseSoftwareMonitor {
    /**
     * @var SoftwareMonitorService
     */
    protected $softwareMonitorService;

    /**
     * @var array
     */
    public $response = [];

    /**
     * @return void
     */
    public function __construct() {
        $this->softwareMonitorService = new SoftwareMonitorService();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function parse($request, $module) {
        try {
            if ($module == VULNERABILITIES_AND_EXPOSURES) {
                $this->processCveData($request);
            } else {
                $this->processSoftwareObsolescence($request);
            }

            return $this->response;

        } catch (\Exception $e) {
            Log::error("Error Alert Export: " . $e->getMessage());
            return ['error' => 'An unexpected error occurred. Please try again.'];
        }
    }

    private function processCveData($request) {
        $cveData = $this->softwareMonitorService->getCveReporting($request);

        foreach ($cveData['data'] as $val) {
            $this->response[] = [
                'CVE' => $val->MaxCVSS,
                'Publisher' => $val->BrandName,
                'Software' => $val->SoftwareNames,
                'InstalledDevices' => $val->InstalledDevices,
                'DeviceNames' => $val->DeviceNames,
            ];
        }
    }

    private function processSoftwareObsolescence($request) {
        $softwareData = $this->softwareMonitorService->getSofwareObsolescence($request);
        $this->response = [
            'Expired' => [],
            'Upcoming' => []
        ];
        $this->processObsolescenceData($softwareData['expired'], 'Expired');
        $this->processObsolescenceData($softwareData['upcoming'], 'Upcoming');
    }

    private function processObsolescenceData($dataSet, $status) {
        foreach ($dataSet as $val) {
            $this->response[$status][] = [
                'Publisher' => $val->BrandName,
                'Software Name' => $val->SoftwareName,
                'BudgetPaymentValue' => $val->BudgetPaymentValue ? $val->BudgetPaymentValue : 0,
                'EOLDate' => $val->EndOfLife ? Carbon::parse($val->EndOfLife)->format('M d, Y') : '',
                'Status' => $status,
                'InstalledDevices' => $val->InstalledDevices,
            ];
        }
    }
}
