<?php

namespace App\Repository\CCM;

use Illuminate\Support\Facades\DB;
use App\Models\Technology\TechAttributes;
use App\Repository\BaseRepository;
use App\Repository\CCM\CCMColumns;
use App\Utils\SortHandler;


/**
 * @SuppressWarnings("php:S112")
 */
class RightSizingRepository extends BaseRepository
{
    /**
     * Right SIZING TABLE
     */
    protected $rightSizingTable = 'SipFinOpsRightsizing';

    /**
     * Fetch platform dropdown data based on the parameters.
     * @return array
     */
    public function getPlatforms(int $clientId, ?array $data = []): array
    {
        try {
            return DB::connection($this->sipConnection)
                ->table('SipFinOpsRightsizing as fr')
                ->join(
                    'SipIntegrationProduct as ip',
                    'fr.Platform',
                    '=',
                    'ip.BrandProductId'
                )
                ->select('fr.Platform', 'ip.ProductDescription')
                ->distinct()
                ->where('fr.ClientId', $clientId)
                ->get()
                ->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Fetch dropdown data based on the request parameters.
     * @return array
     */
    public function getDropDownData(int $clientId, mixed $platform, ?array $data = []): array
    {
        try {

            $dropsownData = DB::connection($this->sipConnection)
                ->table($this->rightSizingTable)
                ->where('ClientId', $clientId)
                ->where('Platform', $platform)
                ->select(
                    'AccountName',
                    'CurrentInstanceType'
                )
                ->groupBy('AccountName', 'CurrentInstanceType')
                ->get();

            // Fetch distinct TechGroupIds and GroupNames from the core database
            $techGroups = DB::connection($this->coreConnection)->table('TechGroup as tg')
                ->join('ItemTech as it', 'tg.TechGroupId', '=', 'it.TechGroupId')
                ->join('ItemTechAttributes as ita', 'it.ItemTechId', '=', 'ita.ItemTechId')
                ->join(
                    'TechAttributes as ta',
                    'ita.AttributeId',
                    '=',
                    'ta.TechAttributesId'
                )
                ->select('tg.TechGroupId', 'tg.GroupName')
                ->where('ta.AttributeName', TechAttributes::RESOURCE_ATTRIBUTE_NAME)
                ->distinct()
                ->get();

            $accounts = $dropsownData->pluck('AccountName')
                ->filter(function ($value) {
                    return !is_null($value) && $value !== '';
                })
                ->unique()
                ->values();

           
            $products = $dropsownData->pluck('CurrentInstanceType')
                ->filter(function ($value) {
                    return !is_null($value) && $value !== '';
                })
                ->unique()
                ->values();

            return [
                'accounts' => $accounts,
                'techGroups' => $techGroups,
                'products' => $products,
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getScannedOn(int $clientId, mixed $platform, ?array $data = []): array
    {
        try {
            $result = DB::connection($this->sipConnection)
            ->table($this->rightSizingTable . ' as sfr')
            ->join('SipWorker as sw', 'sfr.WorkerId', '=', 'sw.WorkerId')
            ->select(
                DB::raw('MAX(sfr.WorkerId) as MaxWorkerId'),
                DB::raw('MAX(sw.StartTime) as ScannedOn')
            )
            ->where('sfr.ClientId', $clientId)
            ->where('sfr.Platform', $platform)
            ->first();

            return [
                'workerId' => $result->MaxWorkerId ?? null,
                'scannedOn' => $result->ScannedOn ?? null,
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getMonitoringCardData(array $data): array
    {
        try {
            // Extract data from the payload
            $clientId = $data["clientId"];
            $platform = $data["platformId"];
            $accounts = $data["Account"];
            $products = $data["Product"];
            $techGroups = $data["TechGroupId"];
            $scannedDate = $data["ScannedDate"];

            // Start building the query
            $query = DB::connection($this->sipConnection)
                ->table($this->rightSizingTable)
                ->select(
                    DB::raw('SUM(CEIL(CurrentPrice * 10) / 10.0) AS CurrentMonthlyPrice'),
                    DB::raw('SUM(CEIL(ProjectedPrice * 10) / 10.0) AS ProjectedMonthlyPrice'),
                    DB::raw('SUM(CEIL(CurrentPrice * 10) / 10.0) - SUM(CEIL(ProjectedPrice * 10) / 10.0) AS ProjectedMonthlySaving')
                )
                ->where('ScannedOn', $scannedDate)
                ->where('ClientId', $clientId)
                ->where('Platform', $platform);

            // Add conditions for Account if provided
            if (!empty($accounts)) {
                $query->whereIn('AccountName', $accounts);
            }

            // Add conditions for Product if provided
            if (!empty($products)) {
                $query->whereIn('CurrentInstanceType', $products);
            }

            // Subquery for ResourceId based on TechGroupId
            if (!empty($techGroups)) {
                $subQuery = DB::connection($this->coreConnection)
                    ->table('ItemTechAttributes as ita')
                    ->join(
                        DB::raw("{$this->coreDatabaseName}.ItemTech as it"),
                        'ita.ItemTechId',
                        '=',
                        'it.ItemTechId'
                    )
                    ->select('ita.TechAttributeValue')
                    ->whereIn('it.TechGroupId', $techGroups)
                    ->distinct();

                $query->whereIn('ResourceId', $subQuery);
            }
            // Execute the query and fetch the result
            $result = $query->first();
            
            return [
               'Current-Monthly-Price' => numberToShortString(
                number_format(ceil((float)($result->CurrentMonthlyPrice ?? 0) * 10) / 10, 1, '.', '')
                ),
               'Projected-Monthly-Price' => numberToShortString(
                number_format(ceil((float)($result->ProjectedMonthlyPrice ?? 0) * 10) / 10, 1, '.', '')
                ),
               'Projected-Monthly-Saving' => numberToShortString(
                number_format(ceil((float)($result->ProjectedMonthlySaving ?? 0) * 10) / 10, 1, '.', '')
                ),
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getCCMData(array $data): array
    {
        try {
            // Extract data from the payload
            $clientId = $data["clientId"];
            $platform = $data["platformId"];
            $accounts = $data["Account"];
            $products = $data["Product"];
            $techGroups = $data["TechGroupId"];
            $scannedDate = $data["ScannedDate"];
            $search = $data["SearchInput"];
            $perPage = getHelperFunctions()->getPerPage($data);

            $selectedColumns = CCMColumns::getRightSizingColumns();
            $searchColumns = CCMColumns::getRightSizingSearchColumns();

             // Get the sorting clause based on the provided sort payload.
             $sort = SortHandler::getSortClause(
                sortPayload: $data['Sort'],
                allowedColumns: $searchColumns,
                defaultColumn: 'Projected-Price',
                defaultDirection: 'desc'
            );

            // Start building the query
            $baseQuery = DB::connection($this->sipConnection)
                ->table('SipFinOpsRightsizing as sf')
                ->select(...$selectedColumns)
                ->where([
                    ['sf.ClientId', '=', $clientId],
                    ['sf.Platform', '=', $platform],
                    ['sf.ScannedOn', '=', $scannedDate],
                  ]);
            
            /**
             * DROP DOWNS FILTERS FOR CCM DATA
             */
            $dropDownColumns = [
                'Group' => $techGroups,
                'Account' => $accounts,
                'Product' => $products,
            ];

            $query = DB::connection($this->sipConnection)->table(DB::raw("({$baseQuery->toSql()}) as sub"))
                ->mergeBindings($baseQuery);

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

             // Apply search filter if a search term is provided.
             $query = $this->applySearchFilter($query, $search, $searchColumns);

             // Apply sorting based on the provided sort clause.
             $query = $this->applySorting($query, $sort);

            // Execute the query and fetch the result
            $result = $query->paginate($perPage);

            // Return the result as an array
            return [
                'data' => $result,
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function ccmMetaData(int $id): array
    {
        try {
            // Fetch the 'MetaData' column from the 'SipFinOpsRightsizing' table
            $metaData = DB::connection($this->sipConnection)
                ->table($this->rightSizingTable)
                ->select('MetaData')
                ->where('Id', $id)
                ->first();

            // Decode the JSON string stored in 'MetaData' into an associative array
            $decodedMetaData = json_decode($metaData->MetaData, true);

            $normalizedMetaData = $this->normalizeNestedJson($decodedMetaData);
            // Return the extracted and formatted metadata as an associative array
            return [
               "data" => $normalizedMetaData
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
