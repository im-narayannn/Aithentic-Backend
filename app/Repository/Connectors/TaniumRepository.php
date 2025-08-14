<?php

namespace App\Repository\Connectors;

use Illuminate\Support\Facades\DB;
use App\Exceptions\CustomException;
use App\Models\DataSource;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Database\QueryException;
use App\Repository\BaseRepository;
use App\Repository\Connectors\Columns\TaniumColumns;

class TaniumRepository extends BaseRepository {
    private string $taniumProductId;
    private string $taniumBrandId;

    /**
     * TaniumRepository constructor.
     */
    public function __construct() {
        $this->taniumProductId = config('connector.tanium.productId');
        $this->taniumBrandId = config('connector.tanium.brandId');
        $this->initializeConstants();
    }

    /**
     * Get the Brand Product ID for Tanium.
     *
     * @return int|null The Brand Product ID for Tanium, or null if not found.
     * @throws CustomException If the query fails.
     */
    public function getTaniumBrandProductId(): ?int {
        try {
            $brandProductId = retrieveBrandProduct(
                $this->taniumProductId,
                $this->taniumBrandId
            )?->BrandProductId;
            return (int) $brandProductId
                ?? throw new CustomException('Brand Product ID not found for Tanium');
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
        $dataSourceId,
        $perPage,
        $search,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = TaniumColumns::getTaniumSelectedColumns();

            $query = DB::connection($this->sipConnection)->table('SipTaniumAsset as sta')
                ->select($selectedColumns)
                ->leftJoin(DB::raw("{$this->coreDatabaseName}.MatchedAssets as ma"), function ($join) use ($dataSourceId, $clientId) {
                    $join->on('sta.AssetId', '=', 'ma.EntityId')
                         ->where('ma.DataSourceId', '=', $dataSourceId)
                         ->where('ma.MatchedAssetsStatus', '=', ACTIVE)
                         ->where('ma.ClientId','=', $clientId);
                })
                ->leftJoin(
                    DB::raw("{$this->coreDatabaseName}.ItemTech as it"),
                    'ma.itemTechId',
                    '=',
                    'it.itemTechId'
                )
                ->leftJoin('SipTaniumCiNetworkAdapter as SNA', function ($join) use ($clientId) {
                    $join->on('SNA.Ipv4Address', '=', 'sta.IpAddress')
                        ->on('SNA.ClientId', '=', DB::raw($clientId))
                        ->on('SNA.AssetId', '=', 'sta.AssetId')
                        ->whereNull('SNA.DeletedBy');
                })
                ->where([
                    ['sta.ClientId', '=', $clientId],
                    ['sta.WorkerId', '=', $workerId],
                    ['sta.ItemTechId', '=', $itemTechId]
                ])
                ->whereNull('sta.DeletedBy');
            $query = $this->applySearchFilter($query, $search, $selectedColumns);
            $query = $this->applyMultipleSorting($query, $sortClauses);
            $data = $query->paginate($perPage);
            $data->getCollection()->transform(function ($item) {
                $item->MacAddress = isset($item->MacAddress) ? explode(',', $item->MacAddress) : '';
                return $item;
            });
            return $data;
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }
}
