<?php

namespace App\Services\v8;

use App\Models\Technology\ItemTech;
use App\Services\Traits\v8\CCMTrait;
use Illuminate\Support\Facades\DB;
use App\Factories\CCMRepositoryFactory;

/**
 * @SuppressWarnings("php:S112")
 */
class CCMService {

    use CCMTrait;

    /**
     * @var string
     */
    protected $conn = 'mysql_dwh';

    /**
     * The database connection name for the SIP database.
     *
     * @var string
     */
    protected $sipConnection = 'mysql_sip';

    /**
     * @var integer
     */
    protected $clientId;

    public function __construct() {
        $this->clientId =  auth('api')->user()->userClientLink->ClientId;
    }

    public function services() {
        try {
            return ['Azure', 'Aws'];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getCostManagementTableName($platform, $baseName) {
        return $platform . $baseName;
    }

    public function minDate($req) {
        try {
            $tableName = $req?->platform === "Azure" ? 'AzureDailyCostCube' : 'AwsDailyCostCube';
            return DB::connection($this->conn)->table($tableName)
                        ->where('ClientId', $this->clientId)
                        ->selectRaw('MIN(CostCubeDate) as CostCubeDate')
                        ->first()->CostCubeDate;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function accounts($req)
    {
        try {
            $tableName = $req?->platform === "Azure" ? 'AzureDailyAccountsCostSummary' : 'AwsDailyCostCube';
            return DB::connection($this->conn)
                ->table($tableName)
                ->where('ClientId', $this->clientId)
                ->select('AccountName')
                ->groupBy('AccountName')
                ->paginate(ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function categories($req) {
        try {
            $tableName = $req?->platform === "Azure" ? 'AzureDailyCostCube' : 'AwsDailyCostCube';
            $data = DB::connection($this->conn)->table($tableName)
                ->selectRaw('Category, Service, Resource')
                ->distinct()
                ->where('ClientId', $this->clientId)
                ->when($req->AccountName && count($req->AccountName),
                        fn($q) => $q->whereIn('AccountName', $req->AccountName))
                ->orderBy('Resource', 'ASC')
                ->get();

            $transformedData = [];

            // Loop through each entry in the original data
            foreach ($data as $item) {
                // Check if the Category already exists
                if (!isset($transformedData['Category'][$item->Category])) {
                    $transformedData['Category'][$item->Category] = [];
                }

                // Check if the Service already exists under the current Category
                if (!isset($transformedData['Category'][$item->Category][$item->Service])) {
                    $transformedData['Category'][$item->Category][$item->Service] = ['Resource' => []];
                }

                // Add the Resource to the correct place (as an array)
                $transformedData['Category'][$item->Category][$item->Service]['Resource'][] = $item->Resource;
            }

            return $transformedData;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function tags($req)
    {
        try {
            $tableName = $req?->platform === "Azure" ? 'AzureDailyTagCostSummary' : 'AwsDailyCostCube';
            return DB::connection($this->conn)->table($tableName)
                ->selectRaw('TagKey, TagValue')
                ->distinct()
                ->where('ClientId', $this->clientId)
                ->whereNotNull('TagKey')
                ->where('TagKey', '!=', '')
                ->whereNotNull('TagValue')
                ->where('TagValue', '!=', '')
                ->orderByRaw('TagKey,TagValue ASC')
                ->get()->groupBy('TagKey');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function regions($req) {
        try {
            $tableName = $req?->platform === "Azure" ? 'AzureDailyRegionCostSummary' : 'AwsDailyCostCube';
            return DB::connection($this->conn)->table($tableName)
                ->selectRaw('Region')
                ->distinct()
                ->where('ClientId', $this->clientId)
                ->get()->pluck('Region')->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function summaryMetrics($req) {
        try {
            $dates = $this->calculateDate($req);
            $tableName = $req?->platform === "Azure" ? 'AzureDailyCostCube' : 'AwsDailyCostCube';

            $accounts = DB::connection($this->conn)->table($tableName)
                ->selectRaw('count(distinct AccountName) as Accounts');

            $regions = DB::connection($this->conn)->table($tableName)
                ->selectRaw('count(distinct Region) as Regions');

            $services = DB::connection($this->conn)->table($tableName)
                ->selectRaw('count(distinct Service) as Services');

            $resources = DB::connection($this->conn)->table($tableName)
                ->selectRaw('count(distinct Resource) as Resources');

            $filteredAccounts = $this->filterAccountResourceTagAndRegion(
                    $this->filterClientAndDate(
                        $accounts,
                        $dates
                    ),
                    $req
            )->first();
            $filteredRegions = $this->filterAccountResourceTagAndRegion(
                    $this->filterClientAndDate(
                        $regions,
                        $dates
                    ),
                    $req
            )->first();
            $filteredServices = $this->filterAccountResourceTagAndRegion(
                $this->filterClientAndDate(
                    $services,
                    $dates
                ),
                $req
            )->first();
            $filteredResources = $this->filterAccountResourceTagAndRegion(
                $this->filterClientAndDate(
                    $resources,
                    $dates
                ),
                $req
            )->first();

            $budgetAmortizedTotalCost = DB::connection($this->conn)->table($tableName)
                        ->selectRaw('ROUND(SUM(CostInBillingCurrency),2) AS TotalSpend,
                            ROUND(SUM(AmortizeCost),2) AS AmortizedCost,
                            ROUND(SUM(BudgetInBillingCurrency),2) AS Budget');

            $budgetAmortizedTotalCost = $this->filterAccountResourceTagAndRegion(
                $this->filterClientAndDate(
                    $budgetAmortizedTotalCost,
                    $dates
                ),
                $req
            )->first();

            $grantTotalCost = DB::connection($this->conn)->table($tableName)
                        ->selectRaw('ROUND(SUM(CostInBillingCurrency),2) AS TotalSpend');

            $grandTotalCost = $this->filterClientAndDate(
                $grantTotalCost,
                $dates
            )->first()->TotalSpend;

            return [
                "TotalAccounts" => $filteredAccounts->Accounts,
                "TotalRegions" => $filteredRegions->Regions,
                "TotalServices" => $filteredServices->Services,
                "Resources" => $filteredResources->Resources,
                "TotalSpend" => round(($budgetAmortizedTotalCost->TotalSpend/($grandTotalCost ?? 1))*100, 2),
                "AmortizedCost" => $budgetAmortizedTotalCost->AmortizedCost,
                "Budget" => $budgetAmortizedTotalCost->Budget,
                "GrandTotal" => $budgetAmortizedTotalCost->TotalSpend
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function totalCost($req) {
        try {
            $tableName = $req?->platform === "Azure" ? 'AzureDailyCostCube' : 'AwsDailyCostCube';
            $budgetAmortizedTotalCost = DB::connection($this->conn)->table($tableName)
                        ->selectRaw('ROUND(SUM(CostInBillingCurrency),2) AS TotalSpend,
                            ROUND(SUM(AmortizeCost),2) AS AmortizedCost,
                            ROUND(SUM(NonAmortizeCost),2) AS NonAmortizedCost,
                            ROUND(SUM(BudgetInBillingCurrency),2) AS Budget,
                            CostCubeDate as Date');

            $dates = $this->calculateDate($req);

            return $this->filterAccountResourceTagAndRegion(
                $this->filterClientAndDate(
                    $budgetAmortizedTotalCost,
                    $dates
                ),
                $req)->groupBy('CostCubeDate')
                ->orderBy('CostCubeDate', 'Asc')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function periodAndGroupBy() {
        try {
            return [
                'Period' => [
                    'Daily',
                    'Monthly',
                    'Quarterly',
                    'Yearly'
                ],
                'GroupByColumn' => [
                    'Tags' => 'TagValue',
                    'Resources' => 'Resource',
                    'Services' => 'Service',
                    'Accounts' => 'AccountName',
                    'Categories' => 'Category',
                    'Regions' => 'Region'
                ]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function overallCostDistribution($req) {
        try {
            $tableName = $req?->platform === "Azure" ? 'AzureDailyCostCube' : 'AwsDailyCostCube';
            $costDistribution = $this->getOverallCostDistribution($req->Period, $req->GroupBy, $tableName);

            $dates = $this->calculateDate($req);

            return $this->filterAccountResourceTagAndRegion(
                $this->filterClientAndDate(
                    $costDistribution,
                    $dates
                ),
                $req)->groupByRaw('1, 2')
                ->orderByRaw('MAX(CostCubeDate) asc')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function costDistribution($req) {
        try {
            $tableName = $req?->platform === "Azure" ? 'AzureDailyCostCube' : 'AwsDailyCostCube';
            $costDistribution = $this->getCostDistribution($req->GroupBy, $tableName);

            $dates = $this->calculateDate($req);

            return $this->filterAccountResourceTagAndRegion(
                $this->filterClientAndDate(
                    $costDistribution,
                    $dates
                ),
                $req)
                ->whereNotNull($req->GroupBy)
                ->groupByRaw('1')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function costBreakdown($req) {
        try {
            $tableName = $req?->platform === "Azure" ? 'AzureDailyCostCube' : 'AwsDailyCostCube';
            $costBreakdown = $this->getCostBreakdown($req->GroupBy, $tableName);

            $dates = $this->calculateDate($req);

            return $this->filterAccountResourceTagAndRegion(
                $this->filterClientAndDate(
                    $costBreakdown,
                    $dates
                ),
                $req)->groupByRaw('1,2')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Fetches dropdown data based on the provided module name, client ID, and platform ID.
     *
     * @param object $req Request object containing moduleName, clientId, and platformId.
     * @return mixed Dropdown data retrieved from the repository.
     * @throws \Exception If an error occurs during processing.
     */
    public function dropDowns($req)
    {
        try {
            // Extract necessary parameters from the request object
            $moduleName = $req->moduleName;
            $clientId = $req->clientId;
            $platformId = $req->platformId;

            // Retrieve the appropriate repository for the given module
            $repository = CCMRepositoryFactory::getRepository($moduleName);

            // Retrieve all request data except the module name
            $requestData = $req->except('moduleName');

            // Fetch and return dropdown data from the repository
            return $repository->getDropDownData($clientId, $platformId, $requestData);

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Retrieves the scanned-on data based on the provided module name, client ID, and platform ID.
     *
     * @param object $req Request object containing moduleName, clientId, and platformId.
     * @return mixed Scanned-on data retrieved from the repository.
     * @throws \Exception If an error occurs during processing.
     */
    public function scannedOn($req)
    {
        try {
            // Extract necessary parameters from the request object
            $moduleName = $req->moduleName;
            $clientId = $req->clientId;
            $platformId = $req->platformId;

            // Retrieve the appropriate repository for the given module
            $repository = CCMRepositoryFactory::getRepository($moduleName);

            // Retrieve all request data except the module name
            $requestData = $req->except('moduleName');

            // Fetch and return scanned-on data from the repository
            return $repository->getScannedOn($clientId, $platformId, $requestData);
        } catch (\Exception $e) {
            // Throw an exception with the original error message
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Retrieve monitoring card data based on the given request parameters.
     *
     * @param \Illuminate\Http\Request $req The request object containing module name and filter data.
     * @return mixed The monitoring card data retrieved from the corresponding repository.
     * @throws \Exception If an error occurs during data retrieval.
     */
    public function monitoringCardsData($req)
    {
        try {
            // Extract the module name from the request
            $moduleName = $req->moduleName;

            // Check if 'submodule' exists in the request and assign its value, or null if it doesn't exist
            $submodule = $req->get('subModuleName') ?? null;

            // Retrieve all request data except the module name
            $data = $req->except('moduleName','subModuleName');

            // Get the appropriate repository instance based on the module name
            $repository = CCMRepositoryFactory::getRepository($moduleName, $submodule);

            // Fetch and return the monitoring card data from the repository
            return $repository->getMonitoringCardData($data);

        } catch (\Exception $e) {
            // Rethrow the exception with its original message
            throw new \Exception($e->getMessage());
        }
    }


    public function ccmData($req) {
        try {
            $moduleName = $req->moduleName;
            $submodule = $req->get('subModuleName') ?? null;
            $data = $req->except('moduleName','subModuleName');
            $repository = CCMRepositoryFactory::getRepository($moduleName, $submodule);
            return $repository->getCCMData($data);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function ccmMetaData($req) {
        try {
            $moduleName = $req->moduleName;
            $id = $req->Id;
            $repository = CCMRepositoryFactory::getRepository($moduleName);
            return $repository->ccmMetaData($id);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function ccmSubModuleTitle($req)
    {
        try {
            $moduleName = $req->moduleName;
            $submodule = $req->get('subModuleName') ?? null;
            $data = $req->except('moduleName', 'subModuleName');
            $repository = CCMRepositoryFactory::getRepository($moduleName, $submodule);
            return $repository->getSubModuleTitle($data);
        } catch (\Exception $e) {
            dd($e->getMessage());
            throw new \Exception($e->getMessage());
        }
    }

    public function getPlatforms($req) {
        try {
            $moduleName = $req->moduleName;
            $clientId = $req->clientId;

            // Retrieve all request data except the module name
            $requestData = $req->except('moduleName');

            $repository = CCMRepositoryFactory::getRepository($moduleName);
            return $repository->getPlatforms($clientId, $requestData);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
