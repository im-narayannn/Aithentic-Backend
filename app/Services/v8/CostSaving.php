<?php

declare(strict_types=1);

namespace App\Services\v8;

use App\Exceptions\CustomException;
use App\Services\v8\BaseService;
use App\Repository\Connectors\CostSavingRepository;
use App\Repository\Connectors\MicrosoftRepository;
use App\Services\Traits\v8\ConnectorTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\v8\Technology;

/**
 * Service class to handle Cost Saving related operations
 */
class CostSaving extends BaseService
{
    use ConnectorTrait;

    /**
     * Repository to handle cost saving related database operations.
     *
     * @var object
     */
    private CostSavingRepository $costSavingRepository;

    /**
     * Repository to handle Microsoft-related database operations.
     *
     * @var object
     */
    private MicrosoftRepository $microsoftRepository;

    /**
     * Client ID of the authenticated user.
     *
     * @var int
     */
    private readonly int $clientId;

    /**
     * Brand product ID for Microsoft 365.
     *
     * @var int
     */
    private readonly int $m365brandProductId;

    /**
     * Worker ID associated with the client and brand product.
     *
     * @var int
     */
    private readonly int $m365workerId;

    /**
     * Brand product ID for Microsoft Entra.
     *
     * @var int
     */
    private readonly int $entraBrandProductId;

    /**
     * Worker ID associated with the client and Entra brand product.
     *
     * @var int
     */
    private readonly int $entraWorkerId;

    /**
     * Tenant ID for the product associated with the item technology ID.
     *
     * @var string
     */
    private readonly string $productTenantId;

    /*
    * Request instance to handle incoming HTTP requests.
    *
    * @var Request
    */
    private Request $request;

    /**
     * Technology instance to handle technology-related operations.
     */
    private Technology $technology;

    /**
     * Format for overspend chart data.
     *
     * @var array
     */
    private $overSpendChartDataFormat = [
        'ProductDisplayName',
        'Inactive',
        'Unassigned',
        'Disabled',
    ];

    // Stores reusable data related to active monitoring status
    private ?array $activeMonitoringData = null;

    // Stores reusable data related to inactive monitoring status
    private ?array $inactiveMonitoringData = null;

    // Stores reusable data related to unassigned monitoring status
    private ?array $unassignedMonitoringData = null;

    // Stores reusable data related to disabled monitoring status
    private ?array $disabledMonitoringData = null;

    // Stores reusable data for current month's monitoring metrics
    private ?array $currentMonthlyMonitoringData = null;

    // Stores reusable data for projected future monitoring metrics
    private ?array $projectedMonthlyMonitoringData = null;

    // Stores reusable data for active license SKU IDs
    private ?array $activeLicenseSkuId = null;

    // Stores reusable data for unassigned license SKU IDs
    private ?array $unassignedLicenseSkuId = null;

    // Stores reusable data for disabled license SKU IDs
    private ?array $disabledLicenseSkuId = null;

    // Stores reusable data for inactive license SKU IDs
    private ?array $inactiveLicenseSkuId = null;


    private const PERIOD_FACTORS = [
        'Monthly'   => 1,
        'Annual'    => 12,
        'Quarterly' => 4,
        '2 Years'   => 24,
        '3 Years'   => 36,
        '4 Years'   => 48,
        '5 Years'   => 60,
        '10 Years'  => 120,
    ];

    /**
     * Constructor to initialize necessary dependencies and authorization.
     */
    public function __construct(
        Request $request,
        CostSavingRepository $costSavingRepository,
        MicrosoftRepository $microsoftRepository,
        Technology $technology
    ) {
        $this->initAuth();
        $this->microsoftRepository = $microsoftRepository;
        $this->costSavingRepository = $costSavingRepository;
        $this->request = $request;
        $this->technology = $technology;
    }

    public function initialize(): void
    {
        $this->clientId = $this->getClientId();
        $this->m365brandProductId = $this->microsoftRepository->getM365BrandProductId();
        $this->entraBrandProductId = $this->microsoftRepository->getEntraBrandProductId();

        $itemTechId = $this->request->ItemTechId;
        $this->m365workerId = $this->getWorkerIdByItemTechId(
            clientId: $this->clientId,
            brandProductId: $this->m365brandProductId,
            itemTechId: $itemTechId
        );

        $this->productTenantId = $this->getProductTenantIdByItemTechId(
            itemTechId: $itemTechId,
            brandProductId: $this->m365brandProductId
        );

        $this->entraWorkerId = $this->microsoftRepository->getEntraWorkerIdByProductTenantId($this->productTenantId, $this->clientId);
    }

    /**
     * Retrieves subscription dropdown options for cost saving suggestions.
     *
     * @param object $req Request object containing optional query parameters like per page
     * @return array Paginated list of subscriptions
     * @throws CustomException If an error occurs during data retrieval
     */
    public function getSubscriptionDropDownItems(Request $req)
    {
        try {
            $this->initialize();
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->search;
            $itemTechId = $req->ItemTechId;

            // Fetch and return the subscription dropdown list using the repository
            return $this->costSavingRepository->getSubscriptionDropDownItems(
                clientId : $this->clientId,
                workerId : $this->m365workerId,
                itemTechId : $itemTechId,
                searchInput: $searchInput,
                perPage : $perPage
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    /**
     * Retrieves overspend analysis data for subscriptions.
     *
     * @param Request $req Request object with pagination parameters.
     * @return array Chart data, format, and SKU IDs.
     * @throws CustomException If data retrieval fails.
     */
    public function getOverSpendAnalysis(Request $req)
    {
        try {
            $this->initialize();
            $brandId = $this->microsoftRepository->getM365BrandId();
            $subscriptionDropDownFilter = $req?->subscriptionDropDownFilter;
            $itemTechId = $req->ItemTechId;

            $unassignedDataQueryAndBindings = $this->costSavingRepository->getUnassignedData(
                clientId: $this->clientId,
                workerId: $this->m365workerId,
                itemTechId: $itemTechId,
                subscriptionDropDownFilter: $subscriptionDropDownFilter
            );

            $disabledDataQueryAndBindings = $this->costSavingRepository->getDisabledData(
                clientId: $this->clientId,
                m365WorkerId: $this->m365workerId,
                entraWorkerId: $this->entraWorkerId,
                itemTechId: $itemTechId,
                subscriptionDropDownFilter: $subscriptionDropDownFilter,
                rawQuery: true
            );

            $inactiveDataQueryAndBindings = $this->costSavingRepository->getInactiveData(
                brandProductId: $this->m365brandProductId,
                brandId: $brandId,
                clientId: $this->clientId,
                workerId: $this->m365workerId,
                itemTechId: $itemTechId,
                subscriptionDropDownFilter: $subscriptionDropDownFilter,
                rawQuery: true
            );

            $results = $this->costSavingRepository->fetchPaginatedOverspendAnalysisData(
                unassignedDataQueryAndBindings: $unassignedDataQueryAndBindings,
                disabledDataQueryAndBindings: $disabledDataQueryAndBindings,
                inactiveDataQueryAndBindings: $inactiveDataQueryAndBindings
            );

            // Transform the results into the desired format
            $resultCollection = collect($results);
            $chartData = $resultCollection->map(function ($item) {
                return [
                    $item->ProductDisplayName,
                    (int) $item->InactiveUsers,
                    (int) $item->UnassignedLicenses,
                    (int) $item->DisabledUsers
                ];
            })->toArray();

            // Create the skuIds mapping
            $skuIds = $resultCollection->pluck('SkuId', 'ProductDisplayName')->toArray();

            return [
                'chartDataFormat' => $this->overSpendChartDataFormat,
                'chartData' => $chartData,
                'skuIds' => $skuIds,
                'total' => count($results),
                'hasMore' => false
            ];
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getCostSavingMonitoringCards(Request $req): array
    {
        try {
            $this->initialize();
            $itemTechId = $req->ItemTechId;
            $subscriptionDropDownFilter = $req?->subscriptionDropDownFilter;
            return [
                "statusCards" => [
                    'active' => $this->getActiveMonitoringCardData($itemTechId , $subscriptionDropDownFilter),
                    'inactive' => $this->getInactiveMonitoringCardData($itemTechId, $subscriptionDropDownFilter),
                    'disabled' => $this->getDisabledMonitoringCardData($itemTechId, $subscriptionDropDownFilter),
                    'unassigned' => $this->getUnassignedMonitoringCardData($itemTechId, $subscriptionDropDownFilter),
                ],
                "priceCards" => [
                    'currentMonthlyPrice' => $this->getCurrentMonthlyPrice($itemTechId, $subscriptionDropDownFilter),
                    'projectedMonthlyPrice' => $this->getProjectedMonthlyPrice($itemTechId, $subscriptionDropDownFilter),
                    'projectedMonthlySavings' => $this->getProjectedMonthlySavings($itemTechId, $subscriptionDropDownFilter),
                ],
            ];
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    /**
     * Retrieves active licenses data for monitoring cards.
     *
     * @return array Active licenses data including price and quantity.
     */
    private function getActiveMonitoringCardData($itemTechId, $subscriptionDropDownFilter): array
    {
        // Return cached result if already calculated
        if ($this->activeMonitoringData !== null) {
            return $this->activeMonitoringData;
        }

        // Get all active SkuIds
        $this->activeLicenseSkuId = $this->costSavingRepository->getActiveLicensesSkuIds(
            clientId: $this->clientId,
            workerId: $this->m365workerId,
            itemTechId: $itemTechId,
            subscriptionDropDownFilter: $subscriptionDropDownFilter
        )?->pluck('SkuId')?->toArray() ?? [];

        $skuWiseLicenseCount =  $this->costSavingRepository->getActiveLicensesQtyByFilter(
            clientId: $this->clientId,
            workerId: $this->m365workerId,
            itemTechId: $itemTechId,
            subscriptionDropDownFilter: $subscriptionDropDownFilter
        ) ?? [];

        $totalQty = array_sum($skuWiseLicenseCount);

        $filteredQty = array_intersect_key($skuWiseLicenseCount, array_flip($this->activeLicenseSkuId));

        $price = $this->getMonitoringCardPrice($this->activeLicenseSkuId, $filteredQty);

        return $this->activeMonitoringData = [
            'price' => (float) number_format($price, 2, '.', '') ?: null,
            'qty'   => (int) $totalQty,
        ];
    }


    /**
     * Retrieves inactive licenses data for monitoring cards.
     *
     * @return array Inactive licenses data including price and quantity.
     */
    private function getInactiveMonitoringCardData($itemTechId , $subscriptionDropDownFilter): array
    {
        // Return cached result if already calculated
        if ($this->inactiveMonitoringData !== null) {
            return $this->inactiveMonitoringData;
        }

        $brandId = $this->microsoftRepository->getM365BrandId();
        $inactiveData = $this->costSavingRepository->getInactiveData(
            brandProductId: $this->m365brandProductId,
            brandId: $brandId,
            clientId: $this->clientId,
            workerId: $this->m365workerId,
            itemTechId: $itemTechId,
            subscriptionDropDownFilter: $subscriptionDropDownFilter,
        ) ?? [];

        $this->inactiveLicenseSkuId = $inactiveData?->pluck('SkuId')?->toArray() ?? [];

        $skuWiseLicenseCount = $inactiveData?->pluck('Inactive', 'SkuId')->toArray() ?? [];

        $totalQty = array_sum($skuWiseLicenseCount);

        $filteredQty = array_intersect_key($skuWiseLicenseCount, array_flip($this->inactiveLicenseSkuId));

        $price = $this->getMonitoringCardPrice($this->inactiveLicenseSkuId, $filteredQty);

        return $this->inactiveMonitoringData = [
            'price' => (float) number_format($price, 2, '.', '') ?: null,
            'qty'   => (int) $totalQty,
        ];
    }

    /**
     * Retrieves unassigned licenses data for monitoring cards.
     *
     * @return array Unassigned licenses data including price and quantity.
     */
    private function getUnassignedMonitoringCardData($itemTechId, $subscriptionDropDownFilter): array
    {
        // Return cached result if already calculated
        if ($this->unassignedMonitoringData !== null) {
            return $this->unassignedMonitoringData;
        }
        // Get unassigned SKU IDs from the repository
        $this->unassignedLicenseSkuId = $this->costSavingRepository->getUnassignedLicensesSkuIds(
            clientId: $this->clientId,
            workerId: $this->m365workerId,
            itemTechId: $itemTechId,
            subscriptionDropDownFilter: $subscriptionDropDownFilter
        )?->pluck('SkuId')?->toArray() ?? [];

        $skuWiseLicenseCount = $this->costSavingRepository->getUnassignedLicensesQtyByFilter(
            clientId: $this->clientId,
            workerId: $this->m365workerId,
            itemTechId: $itemTechId,
            subscriptionDropDownFilter: $subscriptionDropDownFilter
        ) ?? [];

        $totalQty = array_sum($skuWiseLicenseCount);

        $filteredQty = array_intersect_key($skuWiseLicenseCount, array_flip($this->unassignedLicenseSkuId));

        $price = $this->getMonitoringCardPrice($this->unassignedLicenseSkuId, $filteredQty);

        return $this->unassignedMonitoringData = [
            'price' => (float) number_format($price, 2, '.', '') ?: null,
            'qty'   => (int) $totalQty,
        ];
    }

    /**
     * Retrieves disabled licenses data for monitoring cards.
     *
     * @return array Disabled licenses data including price and quantity.
     */
    private function getDisabledMonitoringCardData($itemTechId, $subscriptionDropDownFilter): array
    {
        // Return cached result if already calculated
        if ($this->disabledMonitoringData !== null) {
            return $this->disabledMonitoringData;
        }

        $selectedColumn = ['uld.SkuId', DB::raw('COUNT(uld.SkuId) as `DisabledUsers`')];

        // Get disabled SKU IDs from the repository
        $this->disabledLicenseSkuId = $this->costSavingRepository->getDisabledData(
            clientId: $this->clientId,
            m365WorkerId: $this->m365workerId,
            entraWorkerId: $this->entraWorkerId,
            itemTechId: $itemTechId,
            subscriptionDropDownFilter: $subscriptionDropDownFilter,
        )?->pluck('SkuId')?->toArray() ?? [];

        // Get the quantity of disabled users
        $skuWiseLicenseCount = $this->costSavingRepository->getDisabledData(
            clientId: $this->clientId,
            m365WorkerId: $this->m365workerId,
            entraWorkerId: $this->entraWorkerId,
            itemTechId: $itemTechId,
            subscriptionDropDownFilter: $subscriptionDropDownFilter,
            rawQuery: false,
            selectedColumns: $selectedColumn,
            selectedColumnsAlias: ['SkuId', 'DisabledUsers']
        )?->pluck('DisabledUsers', 'SkuId')->toArray() ?? [];

        $totalQty = array_sum($skuWiseLicenseCount);

        $filteredQty = array_intersect_key($skuWiseLicenseCount, array_flip($this->disabledLicenseSkuId));

        // Get the price of monitoring cards for the disabled SKU IDs
        $price = $this->getMonitoringCardPrice($this->disabledLicenseSkuId, $filteredQty);


        // Cache and return the result
        return $this->disabledMonitoringData = [
            'price' => (float) number_format($price, 2, '.', '') ?: null,
            'qty'   => (int) $totalQty,
        ];
    }

    /**
     * Retrieves current monthly price data for monitoring cards.
     *
     * This method calculates and returns the current monthly price data, which includes
     * the price and quantity of monitoring cards. It uses caching to avoid redundant
     * calculations if the data has already been calculated.
     *
     * @return array Current monthly price data including price and quantity.
     */
    private function getCurrentMonthlyPrice($itemTechId, $subscriptionDropDownFilter): array
    {
        // Check if the result is already cached and return it if so
        if ($this->currentMonthlyMonitoringData !== null) {
            return $this->currentMonthlyMonitoringData;
        }
        // Retrieve license data for each category
        $activeData = $this->getActiveMonitoringCardData($itemTechId , $subscriptionDropDownFilter);
        $unassignedData = $this->getUnassignedMonitoringCardData($itemTechId, $subscriptionDropDownFilter);

        // Calculate the total price of monitoring cards by summing active and unassigned prices.
        $price = ($activeData['price'] ?? 0) + ($unassignedData['price'] ?? 0);
        // Calculate the total quantity of monitoring cards by summing active and unassigned quantities.
        $qty = ($activeData['qty'] ?? 0) + ($unassignedData['qty'] ?? 0);

        // Cache and return the calculated result
        return $this->currentMonthlyMonitoringData = [
            'price' => (float) number_format($price, 2, '.', '') ?: null,
            'qty'   => (int) $qty,
        ];
    }


    /**
     * Calculate and return the projected monthly monitoring price and quantity.
     *
     * Ensures values don't go negative by using max(0, computed_value).
     *
     * @return array An associative array with 'price' and 'qty' keys.
     */
    private function getProjectedMonthlyPrice($itemTechId , $subscriptionDropDownFilter): array
    {
        // Return cached result if already calculated
        if ($this->projectedMonthlyMonitoringData !== null) {
            return $this->projectedMonthlyMonitoringData;
        }

        // Retrieve license data for each category
        $currentMonthlyData = $this->getCurrentMonthlyPrice($itemTechId, $subscriptionDropDownFilter);
        $inactiveData = $this->getInactiveMonitoringCardData($itemTechId, $subscriptionDropDownFilter);
        $unassignedData = $this->getUnassignedMonitoringCardData($itemTechId, $subscriptionDropDownFilter);
        $disabledData = $this->getDisabledMonitoringCardData($itemTechId, $subscriptionDropDownFilter);

        $prices = [
            $currentMonthlyData['price'] ?? 0,
            $inactiveData['price'] ?? 0,
            $unassignedData['price'] ?? 0,
            $disabledData['price'] ?? 0,
        ];

        $qtys = [
            $currentMonthlyData['qty'] ?? 0,
            $inactiveData['qty'] ?? 0,
            $unassignedData['qty'] ?? 0,
            $disabledData['qty'] ?? 0,
        ];

        // Compute final price and quantity, ensuring they are not negative
        $price = getHelperFunctions()->subtractDescending($prices);
        $qty = getHelperFunctions()->subtractDescending($qtys);

        return $this->projectedMonthlyMonitoringData = [
            'price' => (float) number_format($price, 2, '.', '') ?: null,
            'qty'   => (int) $qty,
        ];
    }

    /**
     * Retrieves projected monthly savings data for monitoring cards.
     *
     * This method calculates the difference between the current and projected
     * monthly price and quantity, ensuring that negative values are avoided.
     *
     * @return array Projected monthly savings data including price and quantity.
     */
    private function getProjectedMonthlySavings($itemTechId, $subscriptionDropDownFilter): array
    {
        // Retrieve current and projected monthly data
        $currentMonthlyData = $this->getCurrentMonthlyPrice($itemTechId, $subscriptionDropDownFilter);
        $projectedMonthlyData = $this->getProjectedMonthlyPrice($itemTechId, $subscriptionDropDownFilter);

        // Extract price and quantity from current and projected monthly data
        $prices = [
            $currentMonthlyData['price'] ?? 0,
            $projectedMonthlyData['price'] ?? 0,
        ];

        $qtys = [
            $currentMonthlyData['qty'] ?? 0,
            $projectedMonthlyData['qty'] ?? 0,
        ];

        $price = getHelperFunctions()->subtractDescending($prices);
        $qty = getHelperFunctions()->subtractDescending($qtys);

        return [
            'price' => (float) number_format($price, 2, '.', '') ?: null,
            'qty'   => (int) $qty,
        ];
    }

    /**
     * Retrieves the price of a monitoring card based on SKU ID.
     */
    private function getMonitoringCardPrice(array $skuIds, array $numberOfSubscriptionLicensesBySkuId): float
    {
        // Step 1: Get associative array of skuId => itemTechId
        $skuToItemTechId = $this->costSavingRepository->getItemTechIdsBySkuIds($this->clientId, $skuIds);

        // Step 2: Get enabled license info: collection of (SkuId, Enabled)
        $enabledLicenseData = $this->costSavingRepository->getEnabledLicensesSkuIds(
            clientId: $this->clientId,
            workerId: $this->m365workerId,
            subscriptionDropDownFilter: $skuIds
        );

        // Step 3: Map itemTechId => ['enabled' => enabledQty, 'subscription' => subscriptionQty]
        $itemTechIdWithQty = [];

        // Process enabledLicenseData
        foreach ($enabledLicenseData as $row) {
            $skuId = $row->SkuId;
            $enabledQty = (int) $row->Enabled;

            if (isset($skuToItemTechId[$skuId])) {
                $itemTechId = $skuToItemTechId[$skuId];
                $itemTechIdWithQty[$itemTechId]['enabled'] = $enabledQty;
            }
        }

        // Process numberOfSubscriptionLicensesBySkuId
        foreach ($numberOfSubscriptionLicensesBySkuId as $skuId => $subscriptionQty) {
            if (isset($skuToItemTechId[$skuId])) {
                $itemTechId = $skuToItemTechId[$skuId];
                $itemTechIdWithQty[$itemTechId]['subscription'] = (int) $subscriptionQty;
            }
        }

        // Step 4: Calculate budget
        $budget = $this->getAssetBudget($itemTechIdWithQty);

        return $budget ?? 0;
    }


    /**
     * Retrieves the asset budget based on item tech IDs.
     *
     * @param array $itemTechIds Array of item tech IDs.
     * @return float Total budget cost.
     */
    private function getAssetBudget(array $itemTechIdWithQty): float
    {
        $sum = 0;

        foreach ($itemTechIdWithQty as $itemTechId => $quantities) {
            try {
                $enabledLicenses = isset($quantities['enabled']) ? (int) $quantities['enabled'] : 0;
                $numberOfSubscriptionLicenses = isset($quantities['subscription']) ? (int) $quantities['subscription'] : 0;
                if ($enabledLicenses > 0) {
                    $request = (object)[
                        'ItemTechId' => $itemTechId,
                        'ClientId' => $this->clientId,
                    ];

                    $response = $this->technology->assetBudget($request);

                    $monthlyBudget = $this->calculateBudgetByMonth($response);

                    $subscriptionPerLicensecost = $monthlyBudget / $enabledLicenses;
                    $sum += $subscriptionPerLicensecost * $numberOfSubscriptionLicenses;
                }
            } catch (\Exception $e) {
                throw new CustomException($e->getMessage());
            }
        }
        return $sum;
    }

    /**
     * Calculates the budget based on the response data.
     * Because we need our budget by month, we need to divide the budget cost by the payment period.
     * @param array $formatResponse Response data from the API.
     * @return float Calculated budget.
     */
    private function calculateBudgetByMonth(array $data)
    {
        try {
            $paymentPeriod = $data['PaymentPeriod'] ?? '';
            $budgetCost = $data['BudgetCost'] ?? 0;

            // Check if the period exists in the map
            if (isset(self::PERIOD_FACTORS[$paymentPeriod])) {
                return $budgetCost / self::PERIOD_FACTORS[$paymentPeriod];
            }

            // If the payment period is unknown, return a meaningful default (e.g., null or 0)
            return 0;
        } catch (\Exception $e) {
            throw new CustomException("Error calculating budget: " . $e->getMessage());
        }
    }
}
