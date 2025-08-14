<?php

namespace App\Repository\Connectors;

use Illuminate\Support\Facades\DB;
use App\Services\Traits\v8\ProjectConstantTrait;
use App\Exceptions\CustomException;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Database\QueryException;
use App\Services\Traits\v8\ConnectorReportTrait;
use App\Repository\Technology\TechnologyRepository;

class MicrosoftRepository
{

    // Use project constants trait to access predefined constants.
    use ProjectConstantTrait, ConnectorReportTrait;

    /**
     * @var TechnologyRepository
     */
    protected TechnologyRepository $technologyRepository;

    // Define activity ranges for filtering subscription users based on their last activity.
    protected array $subscriptionActivityRanges = [
        '0-60' => ['start' => 60, 'end' => 0],
        '61-90' => ['start' => 90, 'end' => 61],
        '> 90' => ['start' => null, 'end' => 90],
    ];

    // Constant to reference the UserPrincipalName column in queries.
    private const USERPRINCIPAL_SIPUSER = 'UserPrincipalName_SipUser';

    private readonly string $m365productId;
    private readonly string $brandId;
    private readonly string $entraProductId;

    /**
     * MicrosoftRepository constructor.
     */
    public function __construct()
    {
        $this->m365productId = config('connector.m365.productId');
        $this->brandId = config('connector.m365.brandId');
        $this->entraProductId = config('connector.entraid.productId');
        $this->initializeConstants();
        $this->technologyRepository = new TechnologyRepository();
    }

    /**
     *  Fetch subscription user data based on given query parameters.
     */
    public function getSubscriptionUserData(
        string $subquerySql,
        string $activityColumns,
        string $orderClause,
        array $bindings,
        string $category,
        object $now,
        int $perPage = 10
    ) {

        // Build the query
        $query = DB::connection($this->sipConnection)
            ->table(DB::raw("($subquerySql) as usr"))
            ->selectRaw(
                "usr.ClientId AS ClientId,
                 usr.SkuId AS SkuId,
                 usr.SkuPartNumber_SubsSku AS SkuPartNumber,
                 usr.BrandProductId AS BrandProductId,
                 usr.last_60days,
                 usr.last_90days,
                 usr.old_90days,
                 usr.ProductUserId AS ProductUserId,
                 usr.UserPrincipalName_SipUser AS UserPrincipalName_SipUser,
                 usr.JobTitle AS JobTitle,
                 usr.SkuPartNumber_LicenseDetails AS SkuPartNumber_LicenseDetails,
                 usr.ExchangeLastActivityDate AS ExchangeLastActivityDate,
                 usr.OneDriveLastActivityDate AS OneDriveLastActivityDate,
                 usr.SharePointLastActivityDate AS SharePointLastActivityDate,
                 usr.TeamsLastActivityDate AS TeamsLastActivityDate,
                 usr.YammerLastActivityDate AS YammerLastActivityDate"
            )
            ->where('SkuId', '')
            ->where('ClientId', '')
            ->whereNotNull(self::USERPRINCIPAL_SIPUSER)
            ->setBindings($bindings)
            ->orderByRaw($orderClause);

        // Apply the activity filter using the private method
        $this->applyActivityFilter($query, $activityColumns, $category, $now);

        // Paginate the results
        return $query->paginate($perPage);
    }

    /**
     * Apply activity-based filtering to the query.
     */
    private function applyActivityFilter(
        $query,
        string $activityColumns,
        string $category,
        object $now
    ): void {
        if (array_key_exists($category, $this->subscriptionActivityRanges)) {
            $range = $this->subscriptionActivityRanges[$category];
            $endDate = $now->copy()->subDays($range['end']);

            if ($range['start'] === null) {
                $query->where(DB::raw($activityColumns), '<=', $endDate);
            } else {
                $startDate = $now->copy()->subDays($range['start']);
                $query->whereBetween(DB::raw($activityColumns), [$startDate, $endDate]);
            }
        } else {
            $startDate = $now->copy();
            $query->where(DB::raw($activityColumns), '<=', $startDate);
        }
    }

    public function getM365BrandProductId(): ?int
    {
        try {
            $brandProductId = retrieveBrandProduct($this->m365productId, $this->brandId)?->BrandProductId;

            return $brandProductId
                ?? throw new CustomException('Brand Product ID not found for Microsoft 365');
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    public function getM365BrandId(): ?int
    {
        try {
            return $this->brandId
                ?? throw new CustomException('Brand ID not found for Microsoft 365');
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    public function getEntraBrandProductId(): ?int
    {
        try {
            $brandProductId = retrieveBrandProduct($this->entraProductId, $this->brandId)?->BrandProductId;

            return $brandProductId
                ?? throw new CustomException('Brand Product ID not found for Microsoft Entra');
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Checks if a given ItemTechId has subscription assets associated with it.
     */
    public function hasSubscriptionAssets(
        int|string $clientId,
        object $itemTech
    ): array {
        try {
            $brandProductId = $this->getM365BrandProductId();
            $itemTechId = $itemTech->ItemTechId;
            $parentItemTechIds = $this->getConnectorItemTechIds(
                brandProductId: $brandProductId,
                clientId: $clientId,
            );

            if ($this->isItemTechParent($parentItemTechIds, $itemTechId)) {
                return [
                    'parent' => true,
                    'child' => false,
                    'connectorBrandProductId' => $brandProductId,
                    'subscriptionType' => null
                ];
            }

            $childItemTechIds = $this->technologyRepository
                ->getItemTechHierarchyBaseQuery(
                    itemTechId: $parentItemTechIds,
                    clientId: $clientId,
                    hierarchyType: TechnologyRepository::HIERARCHY_TYPE_CHILD
                )
                ->pluck('ItemTechChildId')
                ->toArray();

            if ($this->isItemTechChild($childItemTechIds, $itemTechId)) {
                $subscriptionType = $this->getSubscriptionType($itemTech);
                return [
                    'parent' => false,
                    'child' => true,
                    'connectorBrandProductId' => $brandProductId,
                    'subscriptionType' => $subscriptionType
                ];
            }

            // Neither parent nor child
            return [
                'parent' => false,
                'child' => false,
                'connectorBrandProductId' => null,
                'subscriptionType' => null
            ];
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Checks if the given ItemTechId is a parent in the ItemTech hierarchy.
     */
    private function isItemTechParent(array $parentItemTechIds, int|string $itemTechId): bool
    {
        return in_array($itemTechId, $parentItemTechIds);
    }

    /**
     * Checks if the given ItemTechId is a child in the ItemTech hierarchy.
     */
    private function isItemTechChild(array $childItemTechIds, int|string $itemTechId): bool
    {
        return in_array($itemTechId, $childItemTechIds);
    }

    protected function getSubscriptionType($itemTech)
    {
        $type = null;
        $subscriptionStatus = DB::connection($this->sipConnection)
            ->table('MicrosoftLicensingServicePlanReference')
            ->where([
                ['GuId', '=', $itemTech->ModelProductName],
                ['ProductDisplayName', '=', $itemTech->Description],
            ])
            ->value('Status');

        $budgetPaymentValue = $itemTech?->CostAttributes['BudgetPaymentValue'];

        if ($subscriptionStatus === ACTIVE) {
            if (is_null($budgetPaymentValue) || $budgetPaymentValue >= 0) {
                $type = 'Paid';
            }
        }

        if ($subscriptionStatus === INACTIVE) {
            if ($budgetPaymentValue > 0) {
                $type = 'Paid';
            }

            if (is_null($budgetPaymentValue) || $budgetPaymentValue == 0) {
                $type = 'Free';
            }
        }

        return $type;
    }

    public function getEntraWorkerIdByProductTenantId($productTenantId, $clientId) {
        try {

            $itemTechId = DB::connection($this->sipConnection)
                ->table('SipIntegrationClient')
                ->where([
                    'ProductTenantId' => $productTenantId,
                    'BrandProductId' => $this->entraProductId,
                    'ClientId' => $clientId
                ])
                ->value('ItemTechId');

            return DB::connection($this->sipConnection)
                ->table('SipWorker')
                ->selectRaw('ifnull(max(WorkerId), 0) as WorkerId')
                ->where([
                    'BrandProductId' => $this->entraProductId,
                    'ClientId' => $clientId,
                    'Status' => COMPLETED,
                    'ItemTechId' => $itemTechId
                ])->value('WorkerId');

        }catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }
}
