<?php

namespace App\Services\v7;

use App\Models\Technology\ItemTech;
use App\Services\Traits\v7\CCMTrait;
use Illuminate\Support\Facades\DB;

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
     * @var integer
     */
    protected $clientId;

    public function __construct() {
        $this->clientId =  auth('api')->user()->userClientLink->ClientId;
    }

    public function services() {
        try {
            return ['Azure'];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function minDate() {
        try {
            return DB::connection($this->conn)->table('AzureDailyCostCube')
                        ->where('ClientId', $this->clientId)
                        ->selectRaw('MIN(CostCubeDate) as CostCubeDate')
                        ->first()->CostCubeDate;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function accounts() {
        try {
            return DB::connection($this->conn)->table('AzureDailyAccountsCostSummary')
                ->where('ClientId', $this->clientId)
                ->select('AccountName')->groupBy('AccountName')
                ->paginate(ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function categories($req) {
        try {
            $data = DB::connection($this->conn)->table('AzureDailyCostCube')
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

    public function tags() {
        try {
            return DB::connection($this->conn)->table('AzureDailyTagCostSummary')
                ->selectRaw('TagKey, TagValue')
                ->distinct()
                ->where('ClientId', $this->clientId)
                ->orderByRaw('TagKey,TagValue ASC')
                ->get()->groupBy('TagKey');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function regions() {
        try {
            return DB::connection($this->conn)->table('AzureDailyRegionCostSummary')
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

            $accounts = DB::connection($this->conn)->table('AzureDailyCostCube')
                ->selectRaw('count(distinct AccountName) as Accounts');

            $regions = DB::connection($this->conn)->table('AzureDailyCostCube')
                ->selectRaw('count(distinct Region) as Regions');

            $services = DB::connection($this->conn)->table('AzureDailyCostCube')
                ->selectRaw('count(distinct Service) as Services');

            $resources = DB::connection($this->conn)->table('AzureDailyCostCube')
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

            $budgetAmortizedTotalCost = DB::connection($this->conn)->table('AzureDailyCostCube')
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

            $grantTotalCost = DB::connection($this->conn)->table('AzureDailyCostCube')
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
            $budgetAmortizedTotalCost = DB::connection($this->conn)->table('AzureDailyCostCube')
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
            $costDistribution = $this->getOverallCostDistribution($req->Period, $req->GroupBy);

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
            $costDistribution = $this->getCostDistribution($req->GroupBy);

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
            $costBreakdown = $this->getCostBreakdown($req->GroupBy);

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
}
