<?php

namespace App\Repository\Connectors;

use Illuminate\Support\Facades\DB;
use App\Exceptions\CustomException;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Database\QueryException;
use App\Repository\BaseRepository;
use App\Repository\Connectors\Columns\IntuneColumns;
use App\Models\DataSource;

class IntuneRepository extends BaseRepository {
    private string $intuneProductId;
    private string $intuneBrandId;

    /**
     * IntuneRepository constructor.
     */
    public function __construct() {
        $this->intuneBrandId = config('connector.intune.brandId');
        $this->intuneProductId = config('connector.intune.productId');
        $this->initializeConstants();
    }

    /**
     * Get the Brand Product ID for Intune.
     *
     * @return int|null The Brand Product ID for Intune, or null if not found.
     * @throws CustomException If the query fails.
     */
    public function getIntuneBrandProductId(): ?int {
        try {
            $brandProductId = retrieveBrandProduct(
                $this->intuneProductId,
                $this->intuneBrandId
            )?->BrandProductId;

            return (int) $brandProductId
                ?? throw new CustomException('Brand Product ID not found for Intune');
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Asset Listing
     *
     * Fetches a paginated list of assets for a specific client and worker.
     * Each record contains various details about the asset, including its name, tag, and other attributes.
     *
     * @param int $clientId The ID of the client to filter assets.
     * @param int $workerId The ID of the worker to filter assets.
     * @param int $itemTechId The technology item ID.
     * @param int $perPage The number of records per page for pagination.
     * @param string|null $search The search term.
     * @param array $sortClauses Array of sorting clauses.
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     * @throws CustomException If the query fails.
     */
    public function getAssetListing(
        $clientId,
        $workerId,
        $itemTechId,
        $perPage,
        $search,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = IntuneColumns::getIntuneSelectedColumns();
            $searchAbleColumns = IntuneColumns::getIntuneSearchableColumns();

            $baseQuery = DB::connection($this->sipConnection)
                ->table('SipIntuneManageDevice as a')
                ->select($selectedColumns)
                ->where('a.client_id', $clientId)
                ->where('a.worker_id', $workerId)
                ->where('a.item_tech_id', $itemTechId);

            $query = DB::connection($this->sipConnection)
                ->query()
                ->fromSub($baseQuery, 'intune_data');

            $query = $this->applySearchFilter($query, $search, $searchAbleColumns);

            $query = $this->applyMultipleSorting($query, $sortClauses);

            return $query->paginate($perPage);
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }


    public function getHardwareDetails($clientId, $workerId, $itemTechId, $deviceId) {
        try {
            $selectedColumns = IntuneColumns::getIntuneHardwareSelectedColumns();

            return DB::connection($this->sipConnection)
                ->table('SipIntuneManageDevice as a')
                ->select($selectedColumns)
                ->where('a.device_id', $deviceId)
                ->where('a.client_id', $clientId)
                ->where('a.item_tech_id', $itemTechId)
                ->where('a.worker_id', $workerId)->get()->toArray();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getAADSoftwareData(
        $clientId,
        $workerId,
        $itemTechId,
        $deviceId,
        $perPage,
        $search,
        array $sortClauses = []
    ) {
        try {
            $searchAbleColumns = IntuneColumns::getIntuneSoftwareSearchableColumns();
            $selectedColumns = IntuneColumns::getIntuneSoftwareSelectedColumns();
            $query = DB::connection($this->sipConnection)
                ->table('SipIntuneDetectedAppsManageDevice as a')
                ->leftJoin('SipIntuneDetectedApp', 'SipIntuneDetectedApp.id', '=', 'a.detected_app_id')
                ->select($selectedColumns)
                ->where('a.device_id', $deviceId)
                ->where('a.client_id', $clientId)
                ->where('a.item_tech_id', $itemTechId)
                ->where('a.worker_id', $workerId);
            $query = $this->applySearchFilter($query, $search, $searchAbleColumns);
            $query = $this->applySorting($query, $sortClauses);
            return $query->paginate($perPage);
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }
}
