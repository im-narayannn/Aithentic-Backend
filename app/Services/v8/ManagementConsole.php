<?php

namespace App\Services\v8;

use App\Exceptions\CustomException;
use App\Models\Technology\ItemTech;
use App\Services\Traits\v8\ManagementConsoleTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class ManagementConsole
{
    use ManagementConsoleTrait;
    /**
     * @var array $response
     */
    protected $response = [];

    /**
     * @var object
     */
    public static $query;

    /**
     * @var \NumberFormatter
     */
    public $formatter;


    /**
     *  This used to setup required params.
     *
     * @param $heading
     * @param $data
     */
    public function  __construct()
    {
        $this->formatter = new \NumberFormatter(US_CURRENCY_FORMAT ,  \NumberFormatter::CURRENCY);
        $this->formatter->setSymbol(\NumberFormatter::CURRENCY_SYMBOL, '');
    }

    public function getAction($request, $module) {
        switch ($module) {
            case "getCurrentQuarter":
                $this->response = $this->getCurrentQuarter();
                break;
            case "getBudgetOverview":
                $this->response = $this->getBudgetOverview($request);
                break;
            case "renewalsOverview":
                $this->response = $this->renewalsOverview($request);
                break;
            case "getTechListing":
                $this->response = $this->getTechListing($request);
                break;
            case "subscriptionOverview":
                $this->response = $this->SubscriptionOverview($request);
                break;
            case "getContractAndLicense":
                $this->response = $this->getContractAndLicense($request);
                break;
            case "getContractAndLicenseDropdown":
                $this->response = $this->getContractAndLicenseDropdown($request);
                break;
            default:
                $this->response = null;
        }
        return $this->response;
    }


    /**
     * return current quarter for logged in user
     */
    private function getCurrentQuarter()
    {
        try {
            $user = auth('api')->user();
            $userClient = $user->userClientLink;

            // Fetch current quarter and all quarters data in one query
            $quartersData = DB::table('v_client_quarters')
                ->where('ClientId', $userClient->ClientId)
                ->first();

            if (!$quartersData || !$quartersData->Q1Start) {
                return []; // No data found
            }

            // Get today's date
            $today = Carbon::today();

            // Define quarters with start and end dates
            $quarters = [
                ['start' => Carbon::parse($quartersData->Q1Start), 'end' => Carbon::parse($quartersData->Q1End)],
                ['start' => Carbon::parse($quartersData->Q2Start), 'end' => Carbon::parse($quartersData->Q2End)],
                ['start' => Carbon::parse($quartersData->Q3Start), 'end' => Carbon::parse($quartersData->Q3End)],
                ['start' => Carbon::parse($quartersData->Q4Start), 'end' => Carbon::parse($quartersData->Q4End)]
            ];

            // Determine the current quarter
            $currentQuarter = null;
            foreach ($quarters as $key => $quarter) {
                if ($today->between($quarter['start'], $quarter['end'])) {
                    $currentQuarter = $key;
                    break;
                }
            }

            // Prepare the response data
            $data = [];
            foreach ($quarters as $key => $quarter) {
                $isCurrent = ($key === $currentQuarter);
                $data[$key] = [
                    'start' => $quarter['start']->toDateString(),
                    'end' => $quarter['end']->toDateString(),
                    'current' => $isCurrent
                ];
            }

            return $data;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * return renewals overview data
     */
    private function renewalsOverview($request)
    {
        try {
            $user = auth('api')->user();
            $userClient = $user->userClientLink;
            $currentDate = Carbon::now();
            $response = $this->getStartDateAndEndDate($request, $currentDate);
            $startDate = $response['startDate'];
            $endDate = $response['endDate'];

            $renwalsData = DB::table('ItemTech as it')
                ->join('TechCostItemTechLink as tcl', 'tcl.ItemTechId', '=', 'it.ItemTechId')
                ->join(TECH_COST_ALIAS, 'tc.TechCostId', '=', 'tcl.TechCostId')
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                ->where('it.ClientId', $userClient->ClientId)
                ->where('it.ItemTechStatus', ACTIVE)
                ->whereNotIn('it.LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED])
                ->selectRaw("
                    COUNT(CASE WHEN it.TechTypesId IN (1,2,3) AND bpm.EndOfLife <= '$startDate' THEN 1 END) AS pastdue_eol_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId IN (1,2,3) AND bpm.EndOfLife <= '$startDate' THEN tc.BudgetPaymentValue END), 0) AS pastdue_eol_budget,

                    COUNT(CASE WHEN it.TechTypesId IN (1,2,3) AND tc.RenewalDate <= '$startDate' THEN 1 END) AS pastdue_renewal_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId IN (1,2,3) AND tc.RenewalDate <= '$startDate' THEN tc.BudgetPaymentValue END), 0) AS pastdue_renewal_budget,

                    COUNT(CASE WHEN it.TechTypesId = 4 AND tc.RenewalDate <= '$startDate' THEN 1 END) AS pastdue_contract_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId = 4 AND tc.RenewalDate <= '$startDate' THEN tc.BudgetPaymentValue END), 0) AS pastdue_contract_budget,

                    COUNT(CASE WHEN it.TechTypesId IN (1,2,3) AND it.WarrantyEndDt <= '$startDate' THEN 1 END) AS pastdue_warranty_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId IN (1,2,3) AND it.WarrantyEndDt <= '$startDate' THEN tc.BudgetPaymentValue END), 0) AS pastdue_warranty_budget,

                    COUNT(CASE WHEN it.TechTypesId = 7 AND tc.RenewalDate <= '$startDate' THEN 1 END) AS pastdue_certificate_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId = 7 AND tc.RenewalDate <= '$startDate' THEN tc.BudgetPaymentValue END), 0) AS pastdue_certificate_budget,

                    COUNT(CASE WHEN it.TechTypesId IN (1,2,3) AND bpm.EndOfLife >= now() AND bpm.EndOfLife BETWEEN '$startDate' AND '$endDate' THEN 1 END) AS upcoming_eol_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId IN (1,2,3) AND bpm.EndOfLife >= now() AND bpm.EndOfLife BETWEEN '$startDate' AND '$endDate' THEN tc.BudgetPaymentValue END), 0) AS upcoming_eol_budget,

                    COUNT(CASE WHEN it.TechTypesId IN (1,2,3) AND tc.RenewalDate >= now() AND tc.RenewalDate BETWEEN '$startDate' AND '$endDate' THEN 1 END) AS upcoming_renewal_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId IN (1,2,3) AND tc.RenewalDate >= now() AND tc.RenewalDate BETWEEN '$startDate' AND '$endDate' THEN tc.BudgetPaymentValue END), 0) AS upcoming_renewal_budget,

                    COUNT(CASE WHEN it.TechTypesId = 4 AND tc.RenewalDate >= now() AND tc.RenewalDate BETWEEN '$startDate' AND '$endDate' THEN 1 END) AS upcoming_contract_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId = 4 AND tc.RenewalDate >= now() AND tc.RenewalDate BETWEEN '$startDate' AND '$endDate' THEN tc.BudgetPaymentValue END), 0) AS upcoming_contract_budget,

                    COUNT(CASE WHEN it.TechTypesId IN (1,2,3) AND it.WarrantyEndDt >= now() AND it.WarrantyEndDt BETWEEN '$startDate' AND '$endDate' THEN 1 END) AS upcoming_warranty_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId IN (1,2,3) AND it.WarrantyEndDt >= now() AND it.WarrantyEndDt BETWEEN '$startDate' AND '$endDate' THEN tc.BudgetPaymentValue END), 0) AS upcoming_warranty_budget,

                    COUNT(CASE WHEN it.TechTypesId = 7 AND tc.RenewalDate >= now() AND tc.RenewalDate BETWEEN '$startDate' AND '$endDate' THEN 1 END) AS upcoming_certificate_count,
                    COALESCE(SUM(CASE WHEN it.TechTypesId = 7 AND tc.RenewalDate >= now() AND tc.RenewalDate BETWEEN '$startDate' AND '$endDate' THEN tc.BudgetPaymentValue END), 0) AS upcoming_certificate_budget
                ")
                ->first();

            return [
                'EndOfLife' => [
                    'TechCount' => $renwalsData->pastdue_eol_count,
                    'Budget' => numberToShortString($renwalsData->pastdue_eol_budget)
                ],
                'OverdueRenewals' => [
                    'TechCount' => $renwalsData->pastdue_renewal_count,
                    'Budget' => numberToShortString($renwalsData->pastdue_renewal_budget)
                ],
                'OverdueContracts' => [
                    'TechCount' => $renwalsData->pastdue_contract_count,
                    'Budget' => numberToShortString($renwalsData->pastdue_contract_budget)
                ],
                'ExpiredWarranties' => [
                    'TechCount' => $renwalsData->pastdue_warranty_count,
                    'Budget' => numberToShortString($renwalsData->pastdue_warranty_budget)
                ],
                'OverdueCerificates' => [
                    'TechCount' => $renwalsData->pastdue_certificate_count,
                    'Budget' => numberToShortString($renwalsData->pastdue_certificate_budget)
                ],
                'UpcomingEndOfLife' => [
                    'TechCount' => $renwalsData->upcoming_eol_count,
                    'Budget' => numberToShortString($renwalsData->upcoming_eol_budget)
                ],
                'UpcomingRenewals' => [
                    'TechCount' => $renwalsData->upcoming_renewal_count,
                    'Budget' => numberToShortString($renwalsData->upcoming_renewal_budget)
                ],
                'UpcomingContracts' => [
                    'TechCount' => $renwalsData->upcoming_contract_count,
                    'Budget' => numberToShortString($renwalsData->upcoming_contract_budget)
                ],
                'WarrantyExpirations' => [
                    'TechCount' => $renwalsData->upcoming_warranty_count,
                    'Budget' => numberToShortString($renwalsData->upcoming_warranty_budget)
                ],
                'UpcomingCertificates' => [
                    'TechCount' => $renwalsData->upcoming_certificate_count,
                    'Budget' => numberToShortString($renwalsData->upcoming_certificate_budget)
                ]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * return budget overview for logged in user
     */
    private function getBudgetOverview($request)
    {
        try {
            $user = auth('api')->user();
            $userClient = $user->userClientLink;
            $techTypes = DB::table('TechTypes')->orderBy('TechTypesId', 'asc')->pluck('TechType')->toArray();
            if (!$request->StartDate || !$request->EndDate || ($request->StartDate > $request->EndDate)) {
                return [
                    'QuartersOverview' => [
                        "remainingBudget" => 0,
                        "UpcomingCost" => 0,
                        "PercentageChange" => 0,
                        "BudgetChange" => 'nochange',
                    ],
                    "TechTypes" => $techTypes,
                    "Data" => []
                ];
            }
            $startDate = $request->StartDate;
            $endDate = $request->EndDate;
            // Get the start date and end date for the previous year
            $previousYearStartDate = Carbon::parse($request->StartDate)->copy()->subYear()->toDateString();
            $previousYearEndDate = Carbon::parse($request->EndDate)->copy()->subYear()->toDateString();

            $budgets = $this->getQuarterBudgets($userClient->ClientId, $startDate, $endDate, $previousYearStartDate, $previousYearEndDate);
            $currentQuarterBudget = $budgets['currentQuarter'];
            $previousYearQuarterBudget = $budgets['previousYearQuarter'];

            if ($previousYearQuarterBudget > $currentQuarterBudget) {
                $percentageChange = getPercentage(
                                    $previousYearQuarterBudget - $currentQuarterBudget,
                                    $currentQuarterBudget
                                );
                $budgetChange = 'decreased';
            } elseif ($previousYearQuarterBudget < $currentQuarterBudget) {
                $percentageChange = getPercentage(
                                    $currentQuarterBudget - $previousYearQuarterBudget,
                                    $currentQuarterBudget
                                );
                $budgetChange = 'increased';
            } else {
                $percentageChange = 0;
                $budgetChange = 'nochange';
            }

            $quarterMonthsData = self::getQuarterMonthsBudget($userClient->ClientId, $startDate, $endDate, $techTypes);

            return [
                    'QuartersOverview' => [
                        "UpcomingCost" => numberToShortString($currentQuarterBudget),
                        "PercentageChange" => $percentageChange,
                        "BudgetChange" => $budgetChange,
                    ],
                    "TechTypes" => $techTypes,
                    "Data" => $quarterMonthsData
                ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * display all tech added by logged in client
     */
    private function getTechListing($request)
    {
        try {
            $user = auth('api')->user();
            $userClient = $user->userClientLink;
            if ($request->TechAge) {
                $sort = getSorting($request->Sort, null, null);
            } else {
                $sort = getSorting($request->Sort, 'BrandName', 'asc');
            }
            // Define an array mapping condition identifiers to corresponding columns for past due calculation
            $conditionColumns = [
                'pastDueEOL' => 'DATEDIFF(NOW(), EndOfLife) AS PastDueDays',
                'pastDueRenewal' => 'DATEDIFF(NOW(), tc.RenewalDate) AS PastDueDays',
                'pastDueWarranty' => 'DATEDIFF(NOW(), WarrantyEndDt) AS PastDueDays',
                'upcomingEOL' => 'DATEDIFF(EndOfLife, now()) AS DaysToDue',
                'upcomingRenewal' => 'DATEDIFF(tc.RenewalDate, now()) AS DaysToDue',
                'upcomingWarranty' => 'DATEDIFF(WarrantyEndDt, now()) AS DaysToDue',
            ];
            $pastDueOrderClause = 'PastDueDays asc, BudgetPaymentValue desc';
            $upcomingOrderClause = 'DaysToDue asc, BudgetPaymentValue desc';
            $orderClauseColumns = [
                'pastDueEOL' => $pastDueOrderClause,
                'pastDueRenewal' => $pastDueOrderClause,
                'pastDueWarranty' => $pastDueOrderClause,
                'upcomingEOL' => $upcomingOrderClause,
                'upcomingRenewal' => $upcomingOrderClause,
                'upcomingWarranty' => $upcomingOrderClause,
            ];

            // Determine the column to use for past due calculation based on $techAge condition
            $daysColumn = $conditionColumns[$request->TechAge] ?? null;
            $orderColumn = $orderClauseColumns[$request->TechAge] ?? null;

            if (isset($sort['Column'])) {
                // If $sortColumn is set, construct the order clause with custom sorting
                $orderClause = $sort['Column'] . ' ' . $sort['Value'];
            } else {
                // If $sortColumn is not set, use only the existing $orderColumn for ordering
                $orderClause = $orderColumn;
            }

            if ($request->TechAge) {
                $query = $this->addRenewalOverviewFilter($request, $daysColumn, $orderClause, $userClient->ClientId);
            } else {
                $query = $this->addBudgetOverviewFilter($request, $orderClause, $userClient->ClientId);
            }

            // Execute the query and fetch the results
            return $query->paginate(!$request->PerPage ? ItemTech::PAGE_COUNT_10 : $request->PerPage);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private function addRenewalOverviewFilter($request, $daysColumn, $orderClause, $clientId)
    {
        try {
            $currentDate = Carbon::now();
            $response = $this->getStartDateAndEndDate($request, $currentDate);
            $startDate = $response['startDate'];
            $endDate = $response['endDate'];
            // Build the query
            $query = DB::table(V_ITEM_TECH_ALIAS)
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->leftJoin('TechCostItemTechLink as tci', 'tci.ItemTechId', '=', 'it.ItemTechId')
                ->leftJoin(TECH_COST_ALIAS, 'tci.TechCostId', '=', 'tc.TechCostId')
                ->leftJoin('Currency as c', 'c.CurrencyId', '=', 'tc.BudgetCurrencyID')
                ->where('it.ItemTechStatus', ACTIVE)
                ->where('it.ClientId', $clientId)
                ->whereNotIn('it.LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED])
                ->leftJoin('TechCostAttribute as tca', function ($join) {
                    $join->on('tci.TechCostId', '=', 'tca.TechCostId')
                            ->where('CostTypeAttributeId', '=', 12);
                })
                ->leftJoin('v_ItemTechAttributes as ita', function ($join) {
                    $join->on('ita.ItemTechId', '=', 'it.ItemTechId')
                            ->where('ita.AttributeName', '=', 'Computer/Host Name');
                })
                ->when(
                    isset($request->SearchInput),
                    fn ($q) => $q->where(fn ($q) => $q->where('BrandName', 'like', "%{$request->SearchInput}%")
                        ->orWhere('bpm.ProductId', 'like', "%{$request->SearchInput}%")
                        ->orWhere('AssignedName', 'like', "%{$request->SearchInput}%")
                        ->orWhere('AssetId', 'like', "%{$request->SearchInput}%"))
                );

                // Apply condition based on drilldown type
                switch ($request->Type) {
                    case 'pastdue_eol':
                        $query->whereIn('it.TechTypesId', [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE])
                            ->where('bpm.EndOfLife', '<=', $startDate);
                        break;

                    case 'pastdue_renewal':
                        $query->whereIn('it.TechTypesId', [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE])
                            ->where('tc.RenewalDate', '<=', $startDate);
                        break;

                    case 'pastdue_contract':
                        $query->where('it.TechTypesId', ItemTech::MAINTENANCE)
                            ->where('tc.RenewalDate', '<=', $startDate);
                        break;

                    case 'pastdue_warranty':
                        $query->whereIn('it.TechTypesId', [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE])
                            ->where('it.WarrantyEndDt', '<=', $startDate);
                        break;

                    case 'pastdue_certificate':
                        $query->where('it.TechTypesId', ItemTech::CERTIFICATE)
                            ->where('tc.RenewalDate', '<=', $startDate);
                        break;

                    case 'upcoming_eol':
                        $query->where('bpm.EndOfLife', '>=', now())
                            ->whereIn('it.TechTypesId', [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE])
                            ->whereBetween('bpm.EndOfLife', [$startDate, $endDate]);
                        break;

                    case 'upcoming_renewal':
                        $query->where('tc.RenewalDate', '>=', now())
                            ->whereIn('it.TechTypesId', [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE])
                            ->whereBetween('tc.RenewalDate', [$startDate, $endDate]);
                        break;

                    case 'upcoming_contract':
                        $query->where('tc.RenewalDate', '>=', now())
                            ->where('it.TechTypesId', ItemTech::MAINTENANCE)
                            ->whereBetween('tc.RenewalDate', [$startDate, $endDate]);
                        break;

                    case 'upcoming_warranty':
                        $query->where('it.WarrantyEndDt', '>=', now())
                            ->whereIn('it.TechTypesId', [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE])
                            ->whereBetween('it.WarrantyEndDt', [$startDate, $endDate]);
                        break;

                    case 'upcoming_certificate':
                        $query->where('tc.RenewalDate', '>=', now())
                            ->where('it.TechTypesId', ItemTech::CERTIFICATE)
                            ->whereBetween('tc.RenewalDate', [$startDate, $endDate]);
                        break;

                    default:
                        // optional: return error if type is not valid
                        throw new CustomException('Invalid type provided for renewal overview');
                }

                return $query->select([
                    'it.ClientId',
                    'it.ItemTechId',
                    'it.GroupName as Item',
                    'it.BrandName as Brand',
                    'bpm.ProductDescription',
                    'it.LifeCycleStatusName as Status',
                    'it.ItemTechStatus',
                    DB::raw($daysColumn),
                    'lt.LocationTypeName as LocationId',
                    'bpm.EndOfLife',
                    'tc.RenewalDate',
                    'tc.BudgetPaymentValue',
                    'c.CurrencyCode as Currency',
                    'it.WarrantyEndDt',
                    'tca.CostTypeAttributeValue as CancellationNoticePeriod',
                    'it.AssignedName as AssignId',
                    'bpm.ProductId',
                    'it.AssetId',
                    'it.BrandId',
                    DB::raw(
                        "CASE WHEN ita.TechAttributeValue = '' THEN NULL " .
                        "ELSE ita.TechAttributeValue END as HostName"
                    )
                ])->orderByRaw($orderClause);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private function addBudgetOverviewFilter($request, $orderClause, $clientId)
    {
        try
        {
            $startDate = $request->StartDate;
            $endDate = $request->EndDate;
            $monthSql = $this->getMonthsSql($clientId, $startDate, $endDate);
            $monthsBudgetSqlQuery = $this->getMonthsBudget($clientId, $monthSql);
            // Build the query
            return DB::table('v_ItemTech as it')
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->leftJoin('TechCostItemTechLink as tci', 'tci.ItemTechId', '=', 'it.ItemTechId')
                ->leftJoin(TECH_COST_ALIAS, 'tci.TechCostId', '=', 'tc.TechCostId')
                ->leftJoin('v_ItemTechAttributes as ita', function ($join) {
                    $join->on('ita.ItemTechId', '=', 'it.ItemTechId')
                            ->where('ita.AttributeName', '=', 'Product Version');
                })
                ->leftJoin('v_ItemTechAttributes as vita', function ($join) {
                    $join->on('ita.ItemTechId', '=', 'it.ItemTechId')
                            ->where('ita.AttributeName', '=', 'Serial Number');
                })
                ->whereExists(function ($query) use ($request, $monthsBudgetSqlQuery) {
                    $query->select(DB::raw(1))
                        ->from(DB::raw('(' . $monthsBudgetSqlQuery . ') as vq'))
                        ->whereColumn('vq.ItemTechId', 'it.ItemTechId')
                        ->where('vq.MonthName', '=', $request->MonthName)
                        ->whereNotNull('vq.BudgetPaymentValue');
                })
                ->when(
                    isset($request->SearchInput),
                    fn ($q) => $q->where(fn ($q) => $q->where('BrandName', 'like', "%{$request->SearchInput}%")
                        ->orWhere('bpm.ProductId', 'like', "%{$request->SearchInput}%")
                        ->orWhere('AssignedName', 'like', "%{$request->SearchInput}%")
                        ->orWhere('AssetId', 'like', "%{$request->SearchInput}%")
                        ->orWhere('tc.BudgetPaymentValue', 'like', "%{$request->SearchInput}%")
                        ->orWhere('vita.TechAttributeValue', 'like', "%{$request->SearchInput}%"))
                )
                ->where('it.ClientId', $clientId)
                ->where('it.TechType', $request->TechType)
                ->select([
                    'it.ClientId',
                    'it.ItemTechId',
                    'it.GroupName as Item',
                    'it.BrandName as Brand',
                    'bpm.ProductDescription',
                    'it.LifeCycleStatusName as Status',
                    'it.ItemTechStatus',
                    'lt.LocationTypeName as LocationId',
                    'tc.BudgetPaymentValue',
                    'it.AssignedName as AssignId',
                    'bpm.ProductId',
                    'it.AssetId',
                    'it.BrandId',
                ])->orderByRaw($orderClause);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * subscription overview
     */
    public function subscriptionOverview($request)
    {
        try {
            $user = auth('api')->user();
            $userClient = $user->userClientLink;
            if (!$request->StartDate || !$request->EndDate) {
                return [];
            }

            $subscriptionAssetsQuery = self::getSubscriptionAssets($userClient->ClientId, $request);
            return DB::connection('mysql_sip')
            ->table(config('database.connections.mysql.database').'.ItemTech AS vi')
            ->selectRaw(
                'vi.ClientId,
                vi.ItemTechId,
                vi.BrandProductId,
                CONCAT(
                    ROUND(
                        (COUNT(s2.ExchangeLastActivityDate < ?
                            OR s2.ExchangeLastActivityDate is null
                        ) / COUNT(
                            s2.ActiveUserDetailId
                        )) * 100, 2), "%") AS InactiveUsers,
                bp.ProductId,
                d.DepartmentName,
                tc.RenewalDate AS RenewalDate,
                tc.PaymentPeriodName AS BillingCycle,
                tc.BudgetPaymentValue AS BudgetPaymentCost,
                b.BrandName AS BrandName'
                , [$request->StartDate]
            )
            ->join(
                    config('database.connections.mysql.database').'.Department AS d',
                    'd.DepartmentId', '=', 'vi.DepartmentId'
                )
            ->join(
                    config('database.connections.mysql.database').'.Brand AS b',
                    'b.BrandId', '=', 'vi.BrandId'
                )
            ->join(
                    config('database.connections.mysql.database').'.BrandProductMaster AS bp',
                    'bp.BrandProductId',
                    '=',
                    'vi.BrandProductId'
                )
            ->join(DB::raw('(' . $subscriptionAssetsQuery . ') as tc'), 'vi.ItemTechId', '=', 'tc.ItemTechId')
            ->leftJoin('SipActiveUserDetail AS s2', 's2.ItemTechId' ,'=', 'vi.ItemTechId')
            ->where('vi.ClientId', $userClient->ClientId)
            ->where('vi.TechTypesId', ItemTech::SUBSCRIPTION)
            ->where('vi.ItemTechStatus', ACTIVE)
            ->groupBy(
                'vi.ClientId',
                'vi.ItemTechId',
                'vi.BrandProductId',
                'bp.ProductId',
                'd.DepartmentName',
                'tc.RenewalDate',
                'tc.PaymentPeriodName',
                'tc.BudgetPaymentValue',
                'b.BrandName'
            )->get()
             ->groupBy('BrandName');
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public function getQuarterMonthsBudget($clientId, $startDate, $endDate, $techTypes) //NOSONAR
    {
        $monthSql = $this->getMonthsSql($clientId, $startDate, $endDate);
        $monthsBudgetSqlQuery = $this->getMonthsBudget($clientId, $monthSql);

        $monthsBudgetOverview = DB::table(DB::raw('(' . $monthsBudgetSqlQuery . ') as tc'))
                    ->selectRaw('
                                MonthName,
                                TechType,
                                SUM(
                                    BudgetPaymentValue
                                ) as TotalMonthlyBudget,
                                count(ItemTechId) as TotalCount
                            ')
                            ->orderBy('start_of_month', 'ASC')
                            ->groupByRaw('MonthName, TechType, start_of_month')->get()->groupBy('MonthName');

        $data = [];
        // Organize budgets by MonthName and TechType
        foreach ($monthsBudgetOverview as $month => $budget) {
            $monthlyBudget = [];
            $monthlyBudget[] = $month;
            $budgetByTechType = [];

            // Collect budgets grouped by TechType
            foreach ($budget as $value) {
                $techType = $value->TechType;
                $totalMonthlyBudget = $value->TotalMonthlyBudget;
                $totalCount = $value->TotalCount;
                $budgetByTechType[$techType] = floatval($totalMonthlyBudget);
                $assetCountsByTechType[$techType] = $totalCount;
            }

            // Fill in the monthly budget array with values for each TechType
            foreach ($techTypes as $type) {
                if (isset($budgetByTechType[$type])) {
                    $monthlyBudget[] = $budgetByTechType[$type];
                } else {
                    $monthlyBudget[] = 0;
                }
            }

            // Build the asset count array for each TechType
            foreach ($techTypes as $type) {
                if (isset($assetCountsByTechType[$type])) {
                    $monthlyBudget[] = $assetCountsByTechType[$type];
                } else {
                    $monthlyBudget[] = 0; // Set count to 0 if TechType has no asset count
                }
            }

            $data[] = $monthlyBudget;
        }

        return $data;
    }

    /**
     * This function retrieves data for the start and end dates of technology contracts dates.
     */
    public function getContractAndLicense($request)
    {
        try {
            $totalCost = 0;
            $clientId  = auth('api')->user()->userClientLink->ClientId;

            /**
             * Fetch techType data from request
             */
            $techType1 = "Maintenance";
            $techType2 = "License";
            $techType3 = "Certificate";
            if ($request->categories && $request->categories != 'all' && $request->categories != 'All Categories') {
                $techType1 = $request->categories;
                $techType2 = "";
                $techType3 = "";
            }

            /**
             *  Fetch start date and end date
             */
            $currentDate = Carbon::now();
            $response = $this->getStartDateAndEndDate($request, $currentDate);
            if (!$response) {
                return [];
            }

            $quarterStartDate = $response['startDate'];
            $quarterEndDate = $response['endDate'];

            $data = DB::table(DB::raw("(
                    SELECT
                        ItemTechId,
                        TechType,
                        name,
                        budgetPayment,
                        TechCostId,
                        Brand,
                        GROUP_CONCAT(StartDate) AS actualStart,
                        GROUP_CONCAT(EndDate) AS actualEnd,
                        GROUP_CONCAT(NoticePeriod) AS noticePeriod_1,
                        CASE
                            WHEN GROUP_CONCAT(NoticePeriod) IS NOT NULL AND GROUP_CONCAT(EndDate) IS NOT NULL
                            THEN DATE_SUB(STR_TO_DATE(GROUP_CONCAT(EndDate), '%Y-%m-%d'),
                            INTERVAL GROUP_CONCAT(NoticePeriod) DAY)
                            ELSE NULL
                        END AS noticePeriod
                    FROM (
                        SELECT
                            it.ItemTechId AS ItemTechId,
                            tt.TechType AS TechType,
                            bpm.ProductDescription AS name,
                            tc.BudgetPaymentValue AS budgetPayment,
                            tc.TechCostId AS TechCostId,
                            b.BrandName AS Brand,
                            tca.CostTypeAttributeId,
                            CostTypeAttributeValue,
                            CASE WHEN tca.CostTypeAttributeId = 10 THEN tca.CostTypeAttributeValue END AS StartDate,
                            CASE WHEN tca.CostTypeAttributeId = 11 THEN tca.CostTypeAttributeValue END AS EndDate,
                            CASE WHEN tca.CostTypeAttributeId = 12 THEN tca.CostTypeAttributeValue END AS NoticePeriod
                        FROM ItemTech AS it
                        LEFT JOIN Brand b ON b.BrandId = it.BrandId AND b.BrandStatus = 'Active'
                        LEFT JOIN BrandProductMaster bpm ON bpm.BrandProductId = it.BrandProductId
                        LEFT JOIN TechTypes AS tt ON tt.TechTypesId = it.TechTypesId
                        LEFT JOIN TechCostItemTechLink tctl ON tctl.ItemTechId = it.ItemTechId
                        LEFT JOIN TechCost AS tc ON tc.TechCostId = tctl.TechCostId
                        LEFT JOIN TechCostAttribute tca ON tca.TechCostId = tctl.TechCostId
                        WHERE it.ClientId = ?
                            AND tt.TechType IN (?, ?, ?)
                            AND it.ItemTechStatus = 'Active'
                            AND tca.CostTypeAttributeId IN (10, 11, 12)
                        ORDER BY tc.TechCostId, tca.CostTypeAttributeId
                    ) p
                    GROUP BY 1, 2, 3, 4, 5, 6
                ) p1"))
                ->selectRaw('p1.*')
                ->setBindings([$clientId, $techType1, $techType2, $techType3])
                ->where('actualStart', '<', 'actualEnd')
                ->where(function ($query) use ($quarterStartDate, $quarterEndDate) {
                    $query->whereBetween('actualStart', [$quarterStartDate, $quarterEndDate])
                        ->orWhereBetween('actualEnd', [$quarterStartDate, $quarterEndDate])
                        ->orWhere(function ($query) use ($quarterEndDate, $quarterStartDate) {
                            $query->where('noticePeriod', '<=', $quarterEndDate)
                                  ->where('actualEnd', '>=', $quarterStartDate);
                        });
                })
                ->orderby('actualEnd', 'ASC')
                ->get();

            foreach ($data as $value) {
                $value->actualStart = Carbon::parse($value->actualStart)->toDateString();
                $value->actualEnd = Carbon::parse($value->actualEnd)->toDateString();

                $value->noticePeriod = null;
                if ($value->noticePeriod_1 && $currentDate->lt($value->actualEnd)) {
                    $daysDiff = Carbon::parse($value->actualEnd)->diffInDays($currentDate->toDateString());
                    if (($value->noticePeriod_1 >= $daysDiff) && ($currentDate->toDateString() < $quarterEndDate)) {
                        $value->noticePeriod = $daysDiff;
                    }
                }

                $value->name .= " | $" . numberToShortString($value->budgetPayment);
                $totalCost += $value->budgetPayment;
            }
            return ['data' => $data, 'totalCost' => numberToShortString($totalCost)];
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function retrieves dropdown data for contract and license.
     */
    public function getContractAndLicenseDropdown($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;

            /**
             *  Fetch start date and end date
             */
            $currentDate = Carbon::now();
            $response = $this->getStartDateAndEndDate($request, $currentDate);
            if (!$response) {
                return [];
            }

            $quarterStartDate = $response['startDate'];
            $quarterEndDate = $response['endDate'];

            $data = DB::table(DB::raw("(
                    SELECT
                    name,
                    count(result) as result,
                    sum(cost) as cost
                FROM
                    (SELECT
                        MIN(name) as name,
                        MIN(result) as result,
                        MIN(cost) as cost,
                        GROUP_CONCAT(actualStart) AS actualStart,
                        GROUP_CONCAT(actualEnd) AS actualEnd,
                        GROUP_CONCAT(noticePeriod_1) AS noticePeriod_1,
                        CASE
                            WHEN
                                GROUP_CONCAT(noticePeriod_1) IS NOT NULL
                                    AND GROUP_CONCAT(actualEnd) IS NOT NULL
                            THEN
                                DATE_SUB(
                                            STR_TO_DATE(GROUP_CONCAT(actualEnd), '%Y-%m-%d'),
                                            INTERVAL GROUP_CONCAT(noticePeriod_1) DAY
                                        )
                            ELSE NULL
                        END AS noticePeriod
                    FROM
                        (SELECT
                        CASE
                                WHEN tt.TechType = 'Maintenance' THEN 'Maintenance'
                                WHEN tt.TechType = 'License' THEN 'License'
                                WHEN tt.TechType = 'Certificate' THEN 'Certificate'
                            END AS name,
                            it.ItemTechId AS result,
                            tc.BudgetPaymentValue AS cost,
                            tc.TechCostId AS techCostId,
                            (CASE
                                WHEN tca.CostTypeAttributeId = 10 THEN tca.CostTypeAttributeValue
                            END) AS actualStart,
                            (CASE
                                WHEN tca.CostTypeAttributeId = 11 THEN tca.CostTypeAttributeValue
                            END) AS actualEnd,
                            (CASE
                                WHEN tca.CostTypeAttributeId = 12 THEN tca.CostTypeAttributeValue
                            END) AS noticePeriod_1
                    FROM
                        ItemTech AS it
                    LEFT JOIN TechTypes AS tt ON tt.TechTypesId = it.TechTypesId
                    JOIN TechCostItemTechLink AS tctl ON tctl.ItemTechId = it.ItemTechId
                    JOIN TechCost AS tc ON tc.TechCostId = tctl.TechCostId
                    LEFT JOIN TechCostAttribute AS tca ON tca.TechCostId = tc.TechCostId
                    WHERE
                        it.ClientId = ?
                            AND it.ItemTechStatus = 'Active'
                            AND tt.TechType IN ('Maintenance' , 'License', 'Certificate')
                            AND tca.CostTypeAttributeId IN (10 , 11, 12)) AS q
                    GROUP BY techCostId) AS q1
                WHERE
                    (
                        (actualStart BETWEEN ? AND ?)
                        OR (actualEnd BETWEEN ? AND ?)
                        OR (noticePeriod <= ? AND actualEnd >= ?)
                    )
                    AND actualStart < actualEnd
                group by name
                ) as q3"))
                ->setBindings([
                    $clientId, $quarterStartDate, $quarterEndDate, $quarterStartDate, $quarterEndDate, $quarterEndDate, $quarterStartDate
                ])
                ->get();

            $totalResult = 0;
            foreach ($data as $val) {
                $val->cost = numberToShortString($val->cost);
                $totalResult += $val->result;
            }
            foreach ($data as $val) {
                $val->value = round(($val->result / $totalResult) * 100) . "%";
            }

            $defaultData = [
                "name" => "All Categories",
                "value" => "",
                "result" => "",
                "cost" => ""
            ];
            $data->prepend($defaultData);
            return $data;
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
}
