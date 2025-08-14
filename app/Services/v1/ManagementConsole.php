<?php

namespace App\Services\v1;

use App\Library\Resources\Uuid;
use App\Models\Company\Company;
use App\Models\Permission\ClientUserModulePermission;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

class ManagementConsole
{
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

            $currentQuarterStart = $quartersData->current_quarter_start_date;
            $currentQuarterEnd = $quartersData->current_quarter_end_date;

            // Determine which quarter is current
            $currentQuarter = null;
            $quarters = [
                ['start' => $quartersData->Q1Start, 'end' => $quartersData->Q1End],
                ['start' => $quartersData->Q2Start, 'end' => $quartersData->Q2End],
                ['start' => $quartersData->Q3Start, 'end' => $quartersData->Q3End],
                ['start' => $quartersData->Q4Start, 'end' => $quartersData->Q4End]
            ];

            foreach ($quarters as $key => $quarter) {
                if ($currentQuarterStart == $quarter['start'] || $currentQuarterEnd == $quarter['end']) {
                    $currentQuarter = $key;
                    break;
                }
            }

            // Prepare the response data
            $data = [];
            foreach ($quarters as $key => $quarter) {
                $isCurrent = ($key === $currentQuarter);
                $data[$key] = [
                    'start' => $quarter['start'],
                    'end' => $quarter['end'],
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
            $upcomingDays = $request->UpcomingDays;
           if ($request->UpcomingDays == 'QuarterEnd' || empty($request->UpcomingDays)) {
                $clientQuarterEnd = DB::table('v_client_quarters')
                        ->where('ClientId', $userClient->ClientId)
                        ->selectRaw('DATEDIFF(current_quarter_end_date, CURDATE()) AS days_difference,
                                        current_quarter_end_date')
                        ->first();
                $upcomingDays = $clientQuarterEnd->days_difference ? $clientQuarterEnd->days_difference : 30;
            }
            // Construct the base query with common constraints
            $allAssetsQuery = DB::table('v_it_tmp_1')
                ->where('ClientId', $userClient->ClientId)
                ->whereNotIn('LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::CANCELLEDNAME]);

            $pastDueEOLs = self::getFilteredPastDueAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE]
            ], 'EndOfLife');

            $pastDueRenewals = self::getFilteredPastDueAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE]
            ], 'RenewalDate');

            $pastDueContracts = self::getFilteredPastDueAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::MAINTENANCE]
            ], 'RenewalDate');

            $pastDueWarranties = self::getFilteredPastDueAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE]
            ], 'WarrantyEndDt');

            $pastDueCertificates = self::getFilteredPastDueAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::CERTIFICATE]
            ], 'RenewalDate');

            $upcomingEOLs = self::getFilteredUpcomingAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE]
            ], 'EndOfLife', $upcomingDays);

            $upcomingRenewals = self::getFilteredUpcomingAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE]
            ], 'RenewalDate', $upcomingDays);

            $upcomingContracts = self::getFilteredUpcomingAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::MAINTENANCE]
            ], 'RenewalDate', $upcomingDays);

            $upcomingWarranties = self::getFilteredUpcomingAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::HARDWARE, ItemTech::SUBSCRIPTION, ItemTech::LICENSE]
            ], 'WarrantyEndDt', $upcomingDays);

            $upcomingCertificates = self::getFilteredUpcomingAssets(clone $allAssetsQuery, [
                'techTypes' => [ItemTech::CERTIFICATE]
            ], 'RenewalDate', $upcomingDays);

            return [
                'EndOfLife' => [
                    'TechCount' => $pastDueEOLs->ItemCount,
                    'Budget' => numberToShortString($pastDueEOLs->TotalBudget),
                    'ItemTech' => $pastDueEOLs->ItemTechIds ?? null
                ],
                'OverdueRenewals' => [
                    'TechCount' => $pastDueRenewals->ItemCount,
                    'Budget' => numberToShortString($pastDueRenewals->TotalBudget),
                    'ItemTech' => $pastDueRenewals->ItemTechIds ?? null
                ],
                'OverdueContracts' => [
                    'TechCount' => $pastDueContracts->ItemCount,
                    'Budget' => numberToShortString($pastDueContracts->TotalBudget),
                    'ItemTech' => $pastDueContracts->ItemTechIds ?? null
                ],
                'ExpiredWarranties' => [
                    'TechCount' => $pastDueWarranties->ItemCount,
                    'Budget' => numberToShortString($pastDueWarranties->TotalBudget),
                    'ItemTech' => $pastDueWarranties->ItemTechIds ?? null
                ],
                'OverdueCerificates' => [
                    'TechCount' => $pastDueCertificates->ItemCount,
                    'Budget' => numberToShortString($pastDueCertificates->TotalBudget),
                    'ItemTech' => $pastDueCertificates->ItemTechIds ?? null
                ],
                'UpcomingEndOfLife' => [
                    'TechCount' => $upcomingEOLs->ItemCount,
                    'Budget' => numberToShortString($upcomingEOLs->TotalBudget),
                    'ItemTech' => $upcomingEOLs->ItemTechIds ?? null
                ],
                'UpcomingRenewals' => [
                    'TechCount' => $upcomingRenewals->ItemCount,
                    'Budget' => numberToShortString($upcomingRenewals->TotalBudget),
                    'ItemTech' => $upcomingRenewals->ItemTechIds ?? null
                ],
                'UpcomingContracts' => [
                    'TechCount' => $upcomingContracts->ItemCount,
                    'Budget' => numberToShortString($upcomingContracts->TotalBudget),
                    'ItemTech' => $upcomingContracts->ItemTechIds ?? null
                ],
                'WarrantyExpirations' => [
                    'TechCount' => $upcomingWarranties->ItemCount,
                    'Budget' => numberToShortString($upcomingWarranties->TotalBudget),
                    'ItemTech' => $upcomingWarranties->ItemTechIds ?? null
                ],
                'UpcomingCerificates' => [
                    'TechCount' => $upcomingCertificates->ItemCount,
                    'Budget' => numberToShortString($upcomingCertificates->TotalBudget),
                    'ItemTech' => $upcomingCertificates->ItemTechIds ?? null
                ]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function getFilteredPastDueAssets($query, $additionalConstraints, $dateColumn) {
        try
        {
            $mainQuery = $query->whereNotNull($dateColumn)
                ->where($dateColumn, '<', now())
                ->whereIn('TechTypesId', $additionalConstraints['techTypes']);

            $countQuery = clone $mainQuery;
            $data = $countQuery->select(
                    DB::raw('count(ItemTechId) as ItemCount'),
                    DB::raw('COALESCE(sum(BudgetPaymentValue), 0)  as TotalBudget')
                   )
                   ->first();
            $itemTechIds = $mainQuery->pluck('ItemTechId');
            $data->ItemTechIds = $itemTechIds;
            return $data;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function getFilteredUpcomingAssets($query, $additionalConstraints, $dateColumn, $upcomingDays) {
        try
        {
            $mainQuery = $query->whereNotNull($dateColumn)
                ->where($dateColumn, '>', now())
                ->whereBetween($dateColumn, [
                    DB::raw('CURDATE()'), DB::raw('CURDATE() + INTERVAL ' . $upcomingDays . ' DAY')
                ])
                ->whereIn('TechTypesId', $additionalConstraints['techTypes']);

            $countQuery = clone $mainQuery;
            $data = $countQuery->select(
                    DB::raw('count(ItemTechId) as ItemCount'),
                    DB::raw('COALESCE(sum(BudgetPaymentValue), 0)  as TotalBudget')
                )
                ->first();
            $itemTechIds = $mainQuery->pluck('ItemTechId');
            $data->ItemTechIds = $itemTechIds;
            return $data;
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
            $quartersData = DB::table('v_client_quarters')
                ->where('ClientId', $userClient->ClientId)
                ->first();

           if (!$quartersData) {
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

            $currentQuarterStart = $quartersData->current_quarter_start_date;
            $currentQuarterEnd = $quartersData->current_quarter_end_date;

           if ($quartersData->Q1Start == $currentQuarterStart || $quartersData->Q1End == $currentQuarterEnd) {
                $currentQuarterColumn = 'Q1Budget';
                $previousQuarterColumn = 'PreviousYearQ1Budget';
                $currentQuarter = 'Q1';
            } elseif ($quartersData->Q2Start == $currentQuarterStart || $quartersData->Q2End == $currentQuarterEnd) {
                $currentQuarterColumn = 'Q2Budget';
                $previousQuarterColumn = 'PreviousYearQ2Budget';
                $currentQuarter = 'Q2';
            } elseif ($quartersData->Q3Start == $currentQuarterStart || $quartersData->Q3End == $currentQuarterEnd) {
                $currentQuarterColumn = 'Q3Budget';
                $previousQuarterColumn = 'PreviousYearQ3Budget';
                $currentQuarter = 'Q3';
            } elseif ($quartersData->Q4Start == $currentQuarterStart || $quartersData->Q4End == $currentQuarterEnd) {
                $currentQuarterColumn = 'Q4Budget';
                $previousQuarterColumn = 'PreviousYearQ4Budget';
                $currentQuarter = 'Q4';
            }
            $currentDate = now()->toDateString();
            $quarterEnd = $currentQuarterEnd ;
            switch ($request->Quarter) {
                case 'Q1':
                    $currentQuarterColumn = 'Q1Budget';
                    $previousQuarterColumn = 'PreviousYearQ1Budget';
                    break;
                case 'Q2':
                    $currentQuarterColumn = 'Q2Budget';
                    $previousQuarterColumn = 'PreviousYearQ2Budget';
                    if ($currentQuarter == 'Q1') {
                        $currentDate =  $quartersData->Q2Start;
                        $quarterEnd = $quartersData->Q2End;
                    }
                    break;
                case 'Q3':
                    $currentQuarterColumn = 'Q3Budget';
                    $previousQuarterColumn = 'PreviousYearQ3Budget';
                    if ($currentQuarter == 'Q1' || $currentQuarter == 'Q2') {
                        $currentDate =  $quartersData->Q3Start;
                        $quarterEnd = $quartersData->Q3End;
                    }
                    break;
                case 'Q4':
                    $currentQuarterColumn = 'Q4Budget';
                    $previousQuarterColumn = 'PreviousYearQ4Budget';
                    if ($currentQuarter == 'Q1' || $currentQuarter == 'Q2' || $currentQuarter == 'Q3') {
                        $currentDate =  $quartersData->Q4Start;
                        $quarterEnd = $quartersData->Q4End;
                    }
                    break;
                default:
                    $currentQuarterColumn;
                    $previousQuarterColumn;
            }

            $clientQuarterData = DB::table('v_quarters_budget_overview')
                            ->selectRaw(
                                "SUM(
                                    ABS(
                                        COALESCE(
                                            SUBSTRING_INDEX(
                                                CAST(
                                                    $currentQuarterColumn AS CHAR), '.', -1
                                                ) * BudgetPaymentValue,0
                                            )
                                        )
                                    ) as currentQuarterBudget,
                                SUM(
                                    ABS(
                                        COALESCE(
                                            SUBSTRING_INDEX(
                                                CAST(
                                                    $previousQuarterColumn AS CHAR), '.', -1
                                                ) * BudgetPaymentValue,0
                                            )
                                        )
                                    ) as prevoiusYearQuarterBudget")->groupBy("ClientId")
                            ->where('ClientId', $userClient->ClientId)->first();
            $currentQuarterBudget = $clientQuarterData->currentQuarterBudget ?? 0;
            $prevoiusYearQuarterBudget = $clientQuarterData->prevoiusYearQuarterBudget ?? 0;
           if ($prevoiusYearQuarterBudget > $currentQuarterBudget) {
                $percentageChange = getPercentage(
                                    $prevoiusYearQuarterBudget - $currentQuarterBudget,
                                    $currentQuarterBudget
                                );
                $budgetChange = 'decreased';
            } elseif ($prevoiusYearQuarterBudget < $currentQuarterBudget) {
                $percentageChange = getPercentage(
                                    $currentQuarterBudget - $prevoiusYearQuarterBudget,
                                    $currentQuarterBudget
                                );
                $budgetChange = 'increased';
            } else {
                $percentageChange = 0;
                $budgetChange = 'nochange';
            }

            $remainingBudget = self::getRemainingBudget($request, $userClient->ClientId, $quarterEnd, $currentDate);

            $quarterMonthsData = self::getQuarterMonthsBudget($request, $userClient->ClientId, $techTypes);

            return [
                    'QuartersOverview' => [
                        "remainingBudget" => numberToShortString($remainingBudget),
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
    private static function getTechListing($request)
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
                $query = self::addRenewalOverviewFilter($request, $daysColumn, $orderClause);
            } else {
                $query = self::addBudgetOverviewFilter($request, $orderClause, $userClient->ClientId);
            }

            // Execute the query and fetch the results
            return $query->paginate(!$request->PerPage ? ItemTech::PAGE_COUNT_10 : $request->PerPage);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function addRenewalOverviewFilter($request, $daysColumn, $orderClause)
    {
        try
        {
            // Build the query
            return DB::table(V_ITEM_TECH_ALIAS)
                ->join('BrandProductMaster as bpm', 'bpm.BrandProductId', '=', 'it.BrandProductId')
                ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->leftJoin('TechCostItemTechLink as tci', 'tci.ItemTechId', '=', 'it.ItemTechId')
                ->leftJoin('TechCost as tc', 'tci.TechCostId', '=', 'tc.TechCostId')
                ->leftJoin('Currency as c', 'c.CurrencyId', '=', 'tc.BudgetCurrencyID')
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
                )
                ->whereIn('it.ItemTechId', $request->ItemTechIds)
                ->select([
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
                ])->orderByRaw($orderClause);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function addBudgetOverviewFilter($request, $orderClause, $clientId)
    {
        try
        {
            // Build the query
            return DB::table('v_ItemTech as it')
                ->join('BrandProductMaster as bpm', 'bpm.BrandProductId', '=', 'it.BrandProductId')
                ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->leftJoin('TechCostItemTechLink as tci', 'tci.ItemTechId', '=', 'it.ItemTechId')
                ->leftJoin('TechCost as tc', 'tci.TechCostId', '=', 'tc.TechCostId')
                ->leftJoin('v_ItemTechAttributes as ita', function ($join) {
                    $join->on('ita.ItemTechId', '=', 'it.ItemTechId')
                            ->where('ita.AttributeName', '=', 'Product Version');
                })
                ->leftJoin('v_ItemTechAttributes as vita', function ($join) {
                    $join->on('ita.ItemTechId', '=', 'it.ItemTechId')
                            ->where('ita.AttributeName', '=', 'Serial Number');
                })
                ->whereExists(function ($query) use ($request) {
                    $query->select(DB::raw(1))
                        ->from('v_quarter_months_budget_overview as vq')
                        ->whereColumn('vq.ItemTechId', 'it.ItemTechId')
                        ->where('vq.MonthName', '=', $request->MonthName)
                        ->whereNotNull('vq.MonthlyBudget');
                })
                ->when(
                    isset($request->SearchInput),
                    fn ($q) => $q->where(fn ($q) => $q->where('BrandName', 'like', "%{$request->SearchInput}%")
                        ->orWhere('bpm.ProductId', 'like', "%{$request->SearchInput}%")
                        ->orWhere('AssignID', 'like', "%{$request->SearchInput}%")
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
                , [$request->start]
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
                    config('database.connections.mysql.database') . '.BrandProductMaster AS bp',
                    'bp.BrandProductId',
                    '=',
                    'vi.BrandProductId'
                )
            ->joinSub(
                self::getSubscriptionAssets($userClient->ClientId, $request),
                'tc',
                function ($join) {
                $join->on('vi.ItemTechId', '=', 'tc.ItemTechId')
                    ->where('tc.BudgetPaymentValue', '<>', 0);
                }
            )
            ->leftJoin('SipActiveUserDetail AS s2', function ($join) {
                $join->on('s2.BrandProductId', '=', 'vi.BrandProductId')
                    ->on('s2.ClientId', '=', 'vi.ClientId')
                    ->where('s2.WorkerId', '=', function ($query) {
                        $query->select(DB::raw('MAX(WorkerId)'))
                            ->from('SipWorker')
                            ->whereColumn('ClientId', '=', 'vi.ClientId')
                            ->whereColumn('BrandProductId', '=', 'vi.BrandProductId')
                            ->limit(1);
                    });
            })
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

    private function getQuarterMonthsBudget($request, $clientId, $techTypes)
    {
        $monthsBudgetOverview = DB::table('v_quarter_months_budget_overview')
                                        ->where('ClientId', $clientId)
                                        ->where('QuarterName', $request->Quarter)
                                        ->selectRaw('
                                            MonthName,
                                            TechType,
                                            SUM(
                                                ABS(
                                                    COALESCE(
                                                        SUBSTRING_INDEX(
                                                            CAST(
                                                                MonthlyBudget AS CHAR), ".", -1
                                                            ) * BudgetPaymentValue,0
                                                        )
                                                    )
                                                ) as TotalMonthlyBudget,
                                            count(ItemTechId) as TotalCount
                                        ')
                                        ->orderBy('MonthDate', 'ASC')
                                        ->groupByRaw('MonthName, TechType, MonthDate')->get()->groupBy('MonthName');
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
                $budgetByTechType[$techType] = $totalMonthlyBudget;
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

    private function getRemainingBudget($request, $clientId, $quarterEnd, $currentDate)
    {
        $upcomingDays = $request->UpcomingDays;
       if ($request->UpcomingDays == 'QuarterEnd' || empty($request->UpcomingDays)) {
            $startDate = Carbon::parse($currentDate);
            $endDate = Carbon::parse($quarterEnd);
            // Calculate the difference in days
            $upcomingDays = $endDate->diffInDays($startDate);
        }

        $remainingBudget = DB::connection()->query()
                            ->fromSub(function ($query) use ($currentDate, $upcomingDays, $clientId)
                            {
                $query->from('v_it_tmp_1')->selectRaw('
                        BudgetPaymentValue,
                        ClientId,
                        CASE
                            WHEN
                                ((PaymentPeriodName = "Once")
                                    AND (FirstPaymentDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND (FirstPaymentDate > ?))
                            THEN "1.1"
                            WHEN
                                ((PaymentPeriodName = "Once")
                                    AND ((FirstPaymentDate < ?)
                                    OR (FirstPaymentDate IS NULL))
                                    AND (RenewalDate IS NOT NULL)
                                    AND (RenewalDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY)))
                            THEN "2.1"
                            WHEN
                                ((PaymentPeriodName = "Annual")
                                    AND (FirstPaymentDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND (FirstPaymentDate > ?))
                            THEN "3.1"
                            WHEN
                                ((PaymentPeriodName = "Annual")
                                    AND (LastPaymentDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND (LastPaymentDate > ?))
                            THEN "4.1"
                            WHEN
                                ((PaymentPeriodName = "Annual")
                                    AND (FirstPaymentDate < ?)
                                    AND (STR_TO_DATE(CONCAT(CONCAT(YEAR(?), "-", MONTH(FirstPaymentDate)), "-",
                                        DAYOFMONTH(FirstPaymentDate)), "%Y-%m-%d")
                                        BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND ((LastPaymentDate is NULL)
                                    OR(LASTPaymentDate > DATE_ADD(?, INTERVAL ? DAY))))
                            THEN "5.1"
                            WHEN
                                ((PaymentPeriodName = "Monthly")
                                    AND (FirstPaymentDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND (FirstPaymentDate > ?)
                                    AND ((LastPaymentDate is NULL)
                                    OR(LastPaymentDate > DATE_ADD(?, INTERVAL ? DAY))))
                            THEN CONCAT("6.",
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM DATE_ADD(?, INTERVAL ? DAY)),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate))
                                        )
                            WHEN
                                ((PaymentPeriodName = "Monthly")
                                    AND (FirstPaymentDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND (FirstPaymentDate > ?)
                                    AND (LastPaymentDate > FirstPaymentDate)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (LastPaymentDate < DATE_ADD(?, INTERVAL ? DAY)))
                            THEN CONCAT("7.",
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate))
                                        )
                            WHEN
                                ((PaymentPeriodName = "Monthly")
                                    AND (FirstPaymentDate < ?)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (LastPaymentDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND (LastPaymentDate > FirstPaymentDate))
                            THEN CONCAT("8.",
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM ?))
                                        )
                            WHEN
                                ((PaymentPeriodName = "Monthly")
                                    AND (FirstPaymentDate < ?)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (LastPaymentDate > FirstPaymentDate)
                                    AND (LastPaymentDate > DATE_ADD(?, INTERVAL ? DAY)))
                            THEN CONCAT("9.",
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM DATE_ADD(?, INTERVAL ? DAY)),
                                        EXTRACT(YEAR_MONTH FROM ?))
                                        )
                            WHEN
                                ((PaymentPeriodName = "Quartely")
                                    AND (FirstPaymentDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND (FirstPaymentDate > ?)
                                    AND ((LastPaymentDate is NULL)
                                    OR(LastPaymentDate > DATE_ADD(?, INTERVAL ? DAY))))
                            THEN CONCAT("10.",
                                        CEILING((PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM DATE_ADD(?, INTERVAL ? DAY)),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate)))/3)
                                        )
                            WHEN
                                ((PaymentPeriodName = "Quartely")
                                    AND (FirstPaymentDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND (FirstPaymentDate > ?)
                                    AND (LastPaymentDate > FirstPaymentDate)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (LastPaymentDate < DATE_ADD(?, INTERVAL ? DAY)))
                            THEN CONCAT("11.",
                                        CEILING((PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate)))/3)
                                        )
                            WHEN
                                ((PaymentPeriodName = "Quartely")
                                    AND (FirstPaymentDate < ?)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (LastPaymentDate BETWEEN ? AND DATE_ADD(?, INTERVAL ? DAY))
                                    AND (LastPaymentDate > FirstPaymentDate))
                            THEN CONCAT("12.",
                                        CEILING((PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM ?)))/3)
                                        )
                            WHEN
                                ((PaymentPeriodName = "Quartely")
                                    AND (FirstPaymentDate < ?)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (LastPaymentDate > FirstPaymentDate)
                                    AND (LastPaymentDate > DATE_ADD(?, INTERVAL ? DAY)))
                            THEN CONCAT("13.",
                                        CEILING((PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM DATE_ADD(?, INTERVAL ? DAY)),
                                        EXTRACT(YEAR_MONTH FROM ?)))/3)
                                        )
                        END AS remaining_budget
                    ', [
                        // Case 1
                        $currentDate, $currentDate, $upcomingDays, $currentDate,

                        // Case 2
                        $currentDate, $currentDate, $currentDate, $upcomingDays,

                        // Case 3
                        $currentDate, $currentDate, $upcomingDays, $currentDate,

                        // Case 4
                        $currentDate, $currentDate, $upcomingDays, $currentDate,

                        // Case 5
                        $currentDate, $currentDate, $currentDate, $currentDate, $upcomingDays,
                        $currentDate, $upcomingDays,

                        // Case 6
                        $currentDate, $currentDate, $upcomingDays, $currentDate,
                        $currentDate, $upcomingDays, $currentDate, $upcomingDays,

                        // Case 7
                        $currentDate, $currentDate, $upcomingDays, $currentDate,
                        $currentDate, $upcomingDays,

                        // Case 8
                        $currentDate, $currentDate, $currentDate, $upcomingDays, $currentDate,

                        // Case 9
                        $currentDate, $currentDate, $upcomingDays, $currentDate,
                        $upcomingDays, $currentDate,

                        // Case 10
                        $currentDate, $currentDate, $upcomingDays, $currentDate,
                        $currentDate, $upcomingDays, $currentDate, $upcomingDays,

                        // Case 11
                        $currentDate, $currentDate, $upcomingDays, $currentDate,
                        $currentDate, $upcomingDays,

                        // Case 12
                        $currentDate, $currentDate, $currentDate, $upcomingDays, $currentDate,

                        // Case 13
                        $currentDate, $currentDate, $upcomingDays, $currentDate,
                        $upcomingDays, $currentDate,
                    ]
                )->where('ClientId', $clientId)
                    ->where('IsItemActive', 1)
                    ->whereNotNull('BudgetPaymentValue')
                    ->whereNotIn('LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::CANCELLEDNAME]);
            }, 't')
            ->selectRaw('
                        SUM(
                            ABS(
                            COALESCE(
                                SUBSTRING_INDEX(
                                    CAST(
                                        remaining_budget AS CHAR), ".", -1
                                    ) * BudgetPaymentValue,0
                                )
                            )
                        ) as remainingBudget')->groupBy('ClientId')->first();
            return $remainingBudget->remainingBudget ?? 0;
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
            $response = self::getStartDateAndEndDateForContractChart($request, $currentDate);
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
                ->where(function ($query) use ($quarterStartDate, $quarterEndDate) {
                    $query->whereBetween('actualStart', [$quarterStartDate, $quarterEndDate])
                        ->orWhereBetween('actualEnd', [$quarterStartDate, $quarterEndDate])
                        ->orWhere(function ($query) use ($quarterEndDate, $quarterStartDate) {
                            $query->where('noticePeriod', '<=', $quarterEndDate)
                                  ->where('actualEnd', '>=', $quarterStartDate);
                        });
                })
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

                $value->name .= " | " . numberToShortString($value->budgetPayment);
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
            $response = self::getStartDateAndEndDateForContractChart($request, $currentDate);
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
                    (actualStart BETWEEN ? AND ?)
                    OR (actualEnd BETWEEN ? AND ?)
                    OR (noticePeriod <= ? AND actualEnd >= ?)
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

    private function getSubscriptionAssets($clientId, $request)
    {
        $startDate = $request->start;
        $endDate = $request->end;

        $quartersData = DB::table('v_client_quarters')
                ->where('ClientId', $clientId)
                ->first();

        $currentQuarterStart = $quartersData->current_quarter_start_date ?? null;
        $currentQuarterEnd = $quartersData->current_quarter_end_date ?? null;

       if ($request->start == $currentQuarterStart && $request->end == $currentQuarterEnd) {
            $startDate = now()->toDateString();
            $endDate = $currentQuarterEnd;
        }

       if ($request->UpcomingDays !== 'QuarterEnd') {
            $start = Carbon::parse($startDate);
            // Calculate the difference in days
            $endDate = $start->addDays($request->UpcomingDays)->format('Y-m-d');
        }

        return DB::connection()
                ->query()
                ->fromSub(
                    function ($query) use ($startDate, $endDate, $clientId) {
                $query->from(config('database.connections.mysql.database').'.v_it_tmp_1')->selectRaw('
                        BudgetPaymentValue,
                        ClientId,
                        ItemTechId,
                        RenewalDate,
                        PaymentPeriodName,
                        CASE
                            WHEN
                                ((PaymentPeriodName = "Once")
                                    AND (FirstPaymentDate BETWEEN ? AND ?)
                                    AND (FirstPaymentDate > ?))
                            THEN "1.1"
                            WHEN
                                ((PaymentPeriodName = "Once")
                                    AND (FirstPaymentDate < ?)
                                    AND (RenewalDate IS NOT NULL)
                                    AND (RenewalDate BETWEEN ? AND ?))
                            THEN "2.1"
                            WHEN
                                ((PaymentPeriodName = "Annual")
                                    AND (FirstPaymentDate BETWEEN ? AND ?)
                                    AND (CostTypeName = "Fixed Length Contract")
                                    AND (CostTypeName <> "Fixed Length Contract")
                                    AND (FirstPaymentDate > ?))
                            THEN "3.1"
                            WHEN
                                ((PaymentPeriodName = "Annual")
                                    AND (LastPaymentDate BETWEEN ? AND ?)
                                    AND (CostTypeName <> "Fixed Length Contract")
                                    AND (LastPaymentDate > ?))
                            THEN "4.1"
                            WHEN
                                ((PaymentPeriodName = "Annual")
                                    AND (FirstPaymentDate < ?)
                                    AND (CostTypeName <> "Fixed Length Contract")
                                    AND (
                                            STR_TO_DATE(CONCAT(CONCAT(YEAR(?), "-", MONTH(FirstPaymentDate)),
                                            "-", DAYOFMONTH(FirstPaymentDate)), "%Y-%m-%d")  BETWEEN ? AND ?
                                        )
                                    AND ((LastPaymentDate is NULL)
                                    OR (LASTPaymentDate > ?)))
                            THEN "5.1"
                            WHEN
                                ((PaymentPeriodName = "Annual")
                                    AND (CostTypeName = "Fixed Length Contract")
                                    AND ((RenewalDate BETWEEN ? AND ?)
                                    OR (FirstPaymentDate BETWEEN ? AND ?)))
                            THEN "6.1"
                            WHEN
                                ((PaymentPeriodName = "Monthly")
                                    AND (FirstPaymentDate BETWEEN ? AND ?)
                                    AND (CostTypeName <> "Fixed Length Contract")
                                    AND (FirstPaymentDate > ?)
                                    AND ((LastPaymentDate is NULL)
                                    OR(LastPaymentDate > ?)))
                            THEN CONCAT("7.",
                                        if ((DAYOFMONTH(FirstPaymentDate) <= DAYOFMONTH(?)),
                                        (PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM ?),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate)) + 1),
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM ?),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate)))
                                        )
                            WHEN
                                ((PaymentPeriodName = "Monthly")
                                    AND (FirstPaymentDate BETWEEN ? AND ?)
                                    AND (CostTypeName <> "Fixed Length Contract")
                                    AND (FirstPaymentDate > ?)
                                    AND (LastPaymentDate > FirstPaymentDate)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (LastPaymentDate < ?))
                            THEN CONCAT("8.",
                                        if ((DAYOFMONTH(FirstPaymentDate) <= DAYOFMONTH(LastPaymentDate)),
                                        (PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate)) + 1),
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate)))
                                    )
                            WHEN
                                ((PaymentPeriodName = "Monthly")
                                    AND (FirstPaymentDate < ?)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (CostTypeName <> "Fixed Length Contract")
                                    AND (LastPaymentDate BETWEEN ? AND ?)
                                    AND (LastPaymentDate > FirstPaymentDate))
                            THEN CONCAT("9.",
                                        if ((DAYOFMONTH(FirstPaymentDate) <= DAYOFMONTH(LastPaymentDate)),
                                        (
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM ?)) + 1),
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM ?)))
                                        )
                            WHEN
                                ((PaymentPeriodName = "Monthly")
                                    AND (FirstPaymentDate < ?)
                                    AND (CostTypeName <> "Fixed Length Contract")
                                    AND ((LastPaymentDate is NULL)
                                    OR (LASTPaymentDate > ?)))
                            THEN CONCAT("10.",
                                        if ((DAYOFMONTH(FirstPaymentDate) <= DAYOFMONTH(?)),
                                        (PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM ?), EXTRACT(YEAR_MONTH FROM ?)) + 1),
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM ?),
                                        EXTRACT(YEAR_MONTH FROM ?)))
                                        )
                            WHEN
                                ((PaymentPeriodName = "Quartely")
                                    AND (FirstPaymentDate BETWEEN ? AND ?)
                                    AND (FirstPaymentDate > ?)
                                    AND ((LastPaymentDate is NULL)
                                    OR(LastPaymentDate > ?)))
                            THEN CONCAT("11.",
                                        CEILING((IF((DAYOFMONTH(FirstPaymentDate) <= DAYOFMONTH(?)),
                                        (PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM ?),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate)) + 1),
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM ?),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate))))/3)
                                    )
                            WHEN
                                ((PaymentPeriodName = "Quartely")
                                    AND (FirstPaymentDate BETWEEN ? AND ?)
                                    AND (FirstPaymentDate > ?)
                                    AND (LastPaymentDate > FirstPaymentDate)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (LastPaymentDate < ?))
                            THEN CONCAT("12.",
                                        CEILING((IF((DAYOFMONTH(FirstPaymentDate) <= DAYOFMONTH(LastPaymentDate)),
                                        (PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate)) + 1),
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM FirstPaymentDate))))/3)
                                        )
                            WHEN
                                ((PaymentPeriodName = "Quartely")
                                    AND (FirstPaymentDate < ?)
                                    AND (LastPaymentDate is NOT NULL)
                                    AND (LastPaymentDate BETWEEN ? AND ?)
                                    AND (LastPaymentDate > FirstPaymentDate))
                            THEN CONCAT("13.",
                                        CEILING((IF((DAYOFMONTH(FirstPaymentDate) <= DAYOFMONTH(LastPaymentDate)),
                                        (PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM ?)) + 1),
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM LastPaymentDate),
                                        EXTRACT(YEAR_MONTH FROM ?))))/3)
                                        )
                            WHEN
                                ((PaymentPeriodName = "Quartely")
                                    AND (FirstPaymentDate < ?)
                                    AND ((LastPaymentDate is NULL)
                                    OR (LASTPaymentDate > ?)))
                            THEN CONCAT("14.",
                                        CEILING((IF((DAYOFMONTH(FirstPaymentDate) <= DAYOFMONTH(?)),
                                        (PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM ?), EXTRACT(YEAR_MONTH FROM ?)) + 1),
                                        PERIOD_DIFF(EXTRACT(YEAR_MONTH FROM ?), EXTRACT(YEAR_MONTH FROM ?))))/3)
                                        )
                        END AS remaining_budget
                    ', [
                        $startDate, $endDate, $startDate, // Case 1
                        $startDate, $startDate, $endDate, // Case 2
                        $startDate, $endDate, $startDate, // Case 3
                        $startDate, $endDate, $startDate, // Case 4
                        $startDate, $startDate, $startDate, $endDate, $endDate,  // Case 5
                        $startDate, $endDate, $startDate, $endDate,  // Case 6
                        $startDate, $endDate, $startDate, $endDate, $endDate, $endDate, $endDate,  // Case 7
                        $startDate, $endDate, $startDate, $endDate,  // Case 8
                        $startDate, $startDate, $endDate, $startDate, $startDate,  // Case 9
                        $startDate, $endDate, $endDate, $endDate, $startDate, $endDate, $startDate,   // Case 10
                        $startDate, $endDate, $startDate, $endDate, $endDate, $endDate, $endDate,  // Case 11
                        $startDate, $endDate, $startDate, $endDate,  // Case 12
                        $startDate, $startDate, $endDate, $startDate, $startDate, // Case 13
                        $startDate, $endDate, $endDate, $endDate, $startDate, $endDate, $startDate, // Case 14
                    ]
                )->where('ClientId', $clientId)
                    ->where('IsItemActive', 1)
                    ->whereNotNull('BudgetPaymentValue')
                    ->whereNotNull('FirstPaymentDate')
                    ->where('TechTypesId', ItemTech::SUBSCRIPTION)
                    ->whereNotIn('LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::CANCELLEDNAME]);
            }, 't'
            )->selectRaw(
                        'ClientId,
                        ItemTechId,
                        RenewalDate,
                        PaymentPeriodName,
                        SUM(
                            ABS(
                            COALESCE(
                                SUBSTRING_INDEX(
                                    CAST(
                                        remaining_budget AS CHAR), ".", -1
                                    ) * BudgetPaymentValue,0
                                )
                            )
                        ) as BudgetPaymentValue')
            ->groupBy(
                'ClientId',
                'ItemTechId',
                'RenewalDate',
                'PaymentPeriodName'
            );
    }

    public function getStartDateAndEndDateForContractChart($request, $currentDate)
    {
        try {
            if ($request->UpcomingDays && $request->UpcomingDays != "QuarterEnd") {
                if ($request->isCurrent == "true") {
                    $startDate = $currentDate->toDateString();
                    $endDate = Carbon::parse($startDate)->addDays($request->UpcomingDays)->toDateString();
                } else {
                    $startDate = Carbon::parse($request->StartDate)->toDateString();
                    $endDate = Carbon::parse($startDate)->addDays($request->UpcomingDays)->toDateString();
                }
                $endDate1 = Carbon::parse($endDate)->addMonths(8)->toDateString();
            } else {
                $startDate = Carbon::parse($request->StartDate)->toDateString();
                $endDate = Carbon::parse($request->EndDate)->toDateString();
                $endDate1 = Carbon::parse($endDate)->addMonths(8)->toDateString();
            }
            return ['startDate' => $startDate, 'endDate' => $endDate, 'endDate_1' => ($endDate1 ?? '')];
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
}
