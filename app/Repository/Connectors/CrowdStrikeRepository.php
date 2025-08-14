<?php

namespace App\Repository\Connectors;

use App\Exceptions\CustomException;
use App\Repository\BaseRepository;
use App\Repository\Connectors\Columns\CrowdStikeColumns;
use Illuminate\Database\QueryException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class CrowdStrikeRepository extends BaseRepository
{
    private string $crowdStrikeProductId;
    private string $crowdStrikeBrandId;

    /**
     * CrowdStrikeRepository constructor.
     */
    public function __construct()
    {
        $this->crowdStrikeBrandId =config('connector.crowdstrike.brandId');
        $this->crowdStrikeProductId = config('connector.crowdstrike.productId');
        $this->initializeConstants();
    }

    /**
     * Get the Brand Product ID for AAD.
     *
     * @return int|null The Brand Product ID for AAD, or null if not found.
     * @throws CustomException If the query fails.
     */
    public function getBrandProductId(): ?int
    {
        try {
            $brandProductId = retrieveBrandProduct($this->crowdStrikeProductId, $this->crowdStrikeBrandId)?->BrandProductId;

            return (int) $brandProductId
                ?? throw new CustomException('Brand Product ID not found for AAD');
        } catch (QueryException $e) {
            // Handle database query exceptions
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
     * @param int $perPage  The number of records per page for pagination.
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     * @throws CustomException If the query fails.
     */
    public function getAssetListing($clientId, $workerId, $itemTechId, $perPage, $search, array $sortClauses = [])
    {
        try {
            $searchAbleColumns = CrowdStikeColumns::getCrowdStrikeSearchableColumns();
            $selectedColumns = CrowdStikeColumns::getCrowdStrikeAssetListingColumns();

            $baseQuery = DB::connection($this->sipConnection)
                ->table('SipCrowdStrikeAssets')
                ->where([
                    ['clientId', '=', $clientId],
                    ['workerId', '=', $workerId],
                    ['itemTechId', '=', $itemTechId],
                ])
                ->whereNull('deletedAt')
                ->select($selectedColumns);

            $query = DB::connection($this->sipConnection)->query()
                ->fromSub($baseQuery, 'asset_data');

            $query = $this->applySearchFilter($query, $search, $searchAbleColumns);

            return $query
            ->when(!empty($sortClauses), function ($q) use ($sortClauses) {
                $this->applyMultipleSorting($q, $sortClauses);
            })
            ->paginate($perPage);
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getHardwareDetails($clientId, $workerId, $itemTechId, $deviceId)
    {
        try {
            $selectedColumns = CrowdStikeColumns::getCrowdStrikeHardwareColumns();

            return DB::connection($this->sipConnection)
                ->table('SipCrowdStrikeAssets')
                ->where([
                    ['clientId', '=', $clientId],
                    ['workerId', '=', $workerId],
                    ['itemTechId', '=', $itemTechId],
                    ['device_id', '=', $deviceId]
                ])
                ->whereNull('deletedAt')
                ->select($selectedColumns)->get();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }
}
