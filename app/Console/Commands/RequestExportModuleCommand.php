<?php

namespace App\Console\Commands;

use App\Console\Commands\Base\BaseAlert;
use App\Console\Commands\Base\BaseLocation;
use App\Console\Commands\Base\BasePartner;
use App\Console\Commands\Base\BaseTeamMember;
use App\Console\Commands\Base\BaseTechnology;
use App\Console\Commands\Base\BaseItemTechLog;
use App\Console\Commands\Base\BaseSoftwareMonitor;
use App\Console\Commands\Core\BaseExportFeatureCommand;
use App\Console\Commands\Core\FileHeader;
use App\Services\v8\ComponentCache\ComponentCacheManager;
use App\Services\v8\ComponentCache\Components\BrandAndSupplierBudget;
use App\Services\v8\ComponentCache\Components\BrandBudget;
use App\Services\v8\ComponentCache\Components\CriticalAgedAssets;
use App\Services\v8\ComponentCache\Components\FiscalYearForecast;
use App\Services\v8\ComponentCache\Components\FiveYearForecast;
use App\Services\v8\ComponentCache\Components\ITSpendForecast;
use App\Services\v8\ComponentCache\Components\PastDueRenewals;
use App\Services\v8\ComponentCache\Components\SupplierAndLocationBudget;
use App\Services\v8\ComponentCache\Components\SupplierBudget;
use App\Services\v8\ComponentCache\Components\UpcomingEOLAssets;
use App\Services\v8\ComponentCache\Components\UpcomingRenewals;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use App\Services\v8\Reports;

/**
| This class used to get multiple request for export
| returning resultant export file (xls,xlsx,tsv,csv)
 */

 /** php:S112 is Used to ignore the throw Generic exception sonar error
* @SuppressWarnings("php:S112")
*/
class RequestExportModuleCommand extends BaseExportFeatureCommand
{

    /**
     * @var BaseTeamMember
     */
    protected $team;

    /**
     * @var BaseLocation
     */
    protected $location;

    /**
     * @var BaseTechnology
     */
    protected $technology;

    /**
     * @var BasePartner
     */
    protected $partner;

    /**
     * @var BaseAlert
     */
    protected $alertReport;

    /**
     * @var BaseItemTechLog
     */
    protected $itemTechLogReport;

    /**
     * @var BaseSoftwareMonitor
     */
    protected $baseSoftwareMonitor;

    /**
     * @var string
     */
    protected $module = '';

    /**
     * @var array
     */
    protected $data = [];

    /**
     * @var array
     */
    protected $headings = [];

    /**
     * @var object
     */
    protected $user;

    /**
     * @var string
     */
    protected $mode = 'single';

    /**
     * @var request
     */
    protected $request;

    /**
     * @var string
     */
    protected $dateFormat = 'm/d/Y';

    /**
     * @var ComponentCacheManager
     */
    protected $componentCacheManager;



    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:export-file
                            {--name="" : this used to get module name}
                            {--mode="" : this used to get export type}
                            {--request=[] : This used to apply filters}
                            {--user="" : This used to get requested User}
                            ';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'This command used to export module data';


    /**
     * Create a new command instance.
     | need to work on the nosonar issues later
     * @return void
     */
    public function __construct($moduleName = null, $request = null, $user = null) {
        parent::__construct();
        // initiate base class team members
        $this->team = new BaseTeamMember(); //NOSONAR
        // base location Class call
        $this->location = new BaseLocation();//NOSONAR
        // initiate base class
        $this->technology = new BaseTechnology();//NOSONAR
        // initiate base class
        $this->partner = new BasePartner();//NOSONAR
        $this->alertReport = new BaseAlert(); //NOSONAR
        $report = new Reports(); //NOSONAR
        $this->itemTechLogReport = new BaseItemTechLog($report); //NOSONAR
        $this->baseSoftwareMonitor = new BaseSoftwareMonitor(); //NOSONAR
        $this->componentCacheManager = new ComponentCacheManager();
        $this->module = $moduleName;
        $this->request = $request;
        $this->user = $user;
    }

    /**
     * This used to return requested heading from parent class.
     *
     * @return void
     */
    private function requestHeading()
    {
        return $this->headings((new FileHeader())->setHeader($this->module));
    }

    /**
     * @return void
     */
    private function export()
    {
        try {
            $timestamp = now()->timestamp;

            // Making collection
            $createdDoc = $this->onStartWithData(
                $timestamp,
                $this->module,
                $this->request->ExportType,
                $this->heading,
                collect($this->data),
            );

            // Parsing collection for creating file
            if ($createdDoc) {
                $filePath = 'Exported-Files/' .
                    encryptDecrypt('encrypt', $this->user->UserId) . '/' .
                    $this->module . '_' .
                    now()->format(DATE_FORMAT_FILE_EXPORT) . '_' .
                    $timestamp . '.' .
                    $this->request->ExportType;

                return Storage::disk(S3_PRIVATE_BUCKET)
                    ->temporaryUrl($filePath, now()->addDay());
            }

            return null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        try {
            // Define a mapping of modules to their corresponding export methods
            $moduleExports = [
                LOCATION                  => 'locationExport',
                TEAM_MEMBER               => 'teammembersExport',
                ASSIGNED_USERS_EXPORT     => 'assignedUsersExport',
                ASSET_HISTORY_EXPORT      => 'assetHistoryExport',
                TECHNOLOGY                => 'technologyExport',
                TECHNOLOGY_DETAILS        => 'technologyExport',
                TECHNOLOGY_PARTNER        => 'technologyExport',
                TECHNOLOGY_LOCATION       => 'technologyExport',
                TECHNOLOGY_PARENT         => 'technologyExport',
                TECHNOLOGY_COMPONENT      => 'technologyExport',
                PARTNER_LISTING           => 'partnerExport',
                PARTNER                   => 'partnerExport',
                PARTNER_SHEETS            => 'iTPerformanceExport',
                AGING_ANALYTICS           => 'agingAnalyticsExport',
                SPEND_FORECAST            => 'spendForecastExport',
                ALERTS_EXPORT             => 'alertsExport',
                ASSET_LOGS                => 'itemTechLogsExport',
                TECHNOLOGY_ADVANCED_VIEW  => 'technologyAdvancedViewExport',
                VULNERABILITIES_AND_EXPOSURES  => 'cveReportExport',
                SOFTWARE_OBSOLESCENCE  => 'softwareObsolescenceExport',
            ];

            // Check if the module exists in the mapping
            if (isset($moduleExports[$this->module])) {
                $method = $moduleExports[$this->module];
                return $this->$method();
            }

            // Return null if no match is found
            return null;
        } catch (\Exception $e) {
            broadcast(new \App\Events\v8\ExportFiles(
                null,
                $this->user->UserId,
                $this->module . '.' . $this->request->ExportType,
                Response::HTTP_INTERNAL_SERVER_ERROR
            ));
        }
    }

    /**
     * @return mixed
     */
    private function locationExport()
    {
        try {
            // setup headers
            $this->heading = $this->requestHeading();
            $this->data = collect($this->location->parse($this->request, $this->user));
            // export file
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @return void
     */
    private function teammembersExport()
    {
        try {
            // get heading
            $this->heading = $this->requestHeading();
            // collect response
            $this->data = $this->team->parse($this->request, $this->user);
            // request export
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function is used to export the assigned user data.
     */
    private function assignedUsersExport()
    {
        try {
            // Retrieve the names of the heading columns
            $this->heading = $this->requestHeading();

            // Fetching assigned user data
            $this->data = $this->team->fetchAssignedUsersListing($this->request);
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @return void
     */
    private function technologyExport()
    {
        try {
            $res = $this->technology->parse($this->request, $this->module);

            // get custom heading
            $this->heading = array_merge($this->requestHeading(), $res['Heading']);
            // collect response
            $this->data  = collect($res['Response']);
            // $this->user = $this->request;
            // request export
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @return void
     */
    private function partnerExport()
    {
        try {
            // get custom heading
            $this->heading = $this->requestHeading();
            // check for requested module
            if ($this->module == PARTNER) {
                // collect data from details
                $res = $this->partner->parse($this->request, PARTNER, $this->heading, $this->user);
                $this->data = $res['Data'];
                $this->heading = $res['Heading'];
            } else {
                // collect data from listing
                $this->data = $this->partner->parse($this->request, PARTNER_LISTING, null, $this->user);
            }
            $this->user = $this->request;
            // request export
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @return void
     */
    private function iTPerformanceExport()
    {
        try {
            // get custom heading
            $this->heading = $this->requestHeading();
            $exportData = [];
            $brandBudgetData = $this->componentCacheManager->get(new BrandBudget, $this->request->ClientId);
            $brandSupplierBudgetData = $this->componentCacheManager->get(new BrandAndSupplierBudget, $this->request->ClientId);
            $supplierAndBudgetPayment = $this->componentCacheManager->get(new SupplierBudget, $this->request->ClientId);
            $supplierAndLocationAndBudgetPayment = $this->componentCacheManager->get(new SupplierAndLocationBudget, $this->request->ClientId);
            $exportData[BRAND_BUDGET_CHECK] = $brandBudgetData;
            $exportData[SUPPLIER_BUDGET_CHECK] = $supplierAndBudgetPayment;
            $exportData[BRAND_SUPPLIER_BUDGET_CHECK] = $brandSupplierBudgetData;
            $exportData[SUPPLIER_LOCATION_BUDGET_CHECK] = $supplierAndLocationAndBudgetPayment;
            $this->data = $exportData;
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Export the brand report.
     *
     * This function generates and exports a brand report by retrieving
     * various data related to brand budgets, supplier budgets, and support partner budgets.
     *
     * @throws \Exception if an error occurs during the export process.
     * @return mixed The result of the export process.
     */
    private function spendForecastExport()
    {
        try {
            // get custom heading
            $this->heading = $this->requestHeading();
            $exportData = [];
            $forecastAndYtddata = $this->componentCacheManager->get(new FiscalYearForecast, $this->request->ClientId);
            $itSpendAssetsFY = $this->componentCacheManager->get(new ITSpendForecast, $this->request->ClientId);
            $technologySpendForecast = $this->componentCacheManager->get(new FiveYearForecast, $this->request->ClientId);
            $exportData[FORECAST_AND_YTD_DATA] = $forecastAndYtddata;
            $exportData[IT_SPEND_FY] = $itSpendAssetsFY;
            $exportData[TECHNOLOGY_SPEND_FORECAST] = $technologySpendForecast;
            $this->data = $exportData;
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Export the brand report.
     *
     * This function generates and exports a assets report by retrieving
     * various data related to Finacial year YTD and forecast.
     *
     * @throws \Exception if an error occurs during the export process.
     * @return mixed The result of the export process.
     */
    private function agingAnalyticsExport()
    {
        try {
            // get custom heading
            $this->heading = $this->requestHeading();
            $exportData = [];
            $criticalAgedAssets = $this->componentCacheManager->get(new CriticalAgedAssets, $this->request->ClientId);
            $pastDueRenewalAssets = $this->componentCacheManager->get(new PastDueRenewals, $this->request->ClientId);
            $upcomingRenewalAssets = $this->componentCacheManager->get(new UpcomingRenewals, $this->request->ClientId);
            $upcomingEOLAssets = $this->componentCacheManager->get(new UpcomingEOLAssets, $this->request->ClientId);
            $exportData[CRITICAL_AGED_ASSET] = $criticalAgedAssets;
            $exportData[PAST_DUE_RENEWALS_ASSET] = $pastDueRenewalAssets;
            $exportData[UPCOMING_RENEWALS_ASSET] = $upcomingRenewalAssets;
            $exportData[UPCOMING_EOL_ASSET] = $upcomingEOLAssets;
            $this->data = $exportData;
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function is used to export the listing of asset history of assigned users.
     */
    private function assetHistoryExport()
    {
        try {
            // Retrieve the names of the heading columns
            $this->heading = $this->requestHeading();

            // Fetching assigned user data
            $this->data = $this->team->fetchAssetHistoryListing($this->request);
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function alertsExport()
    {
        try {
            // get custom heading
            $this->heading = $this->requestHeading();
            $this->data = $this->alertReport->parse($this->request, $this->user);
            return $this->export();
        } catch (\Exception $e) {
            Log::channel('queue_custom_channel')->info($e->getMessage());
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function itemTechLogsExport(){
        try {
            // get custom heading
            $header = $this->requestHeading();
            $newHeading = [];
            foreach ($this->request->columnModel as $column) {
                array_push($newHeading, $header[$column]);
            }
            $this->heading = $newHeading;
            $this->data = $this->itemTechLogReport->parse($this->request, $this->user);
            return $this->export();
        } catch (\Exception $e) {
            Log::channel('queue_custom_channel')->info($e->getMessage());
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function technologyAdvancedViewExport(){
        try {
            $this->request->AdvancedView = true;
            $res = $this->technology->parse($this->request, $this->module);
            // get custom heading
            $this->heading = array_merge($this->requestHeading(), $res['Heading']);
            $this->heading[0] = 'Group';
            // collect response
            $this->data  = collect($res['Response']);
            // $this->user = $this->request;
            // request export
            return $this->export();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function cveReportExport(){
        try {
            // get custom heading
            $this->heading = $this->requestHeading();
            $this->data = $this->baseSoftwareMonitor->parse($this->request, $this->module);
            return $this->export();
        } catch (\Exception $e) {
            Log::channel('queue_custom_channel')->info($e->getMessage());
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function softwareObsolescenceExport(){
        try {
            // get custom heading
            $this->heading = $this->requestHeading();
            $this->data = $this->baseSoftwareMonitor->parse($this->request, $this->module);
            return $this->export();
        } catch (\Exception $e) {
            Log::channel('queue_custom_channel')->info($e->getMessage());
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
