<?php

namespace App\Repository\CCM;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Repository\BaseRepository;
use App\Repository\CCM\CCMColumns;
use App\Utils\SortHandler;


/**
 * @SuppressWarnings("php:S112")
 */
class DiscountCommitmentRepository extends BaseRepository
{
    /**
     * Fetch platform dropdown data based on the parameters.
     * @return array
     */
    public function getPlatforms(int $clientId, ?array $data = []): array
    {
        try {
            return DB::connection($this->sipConnection)
                ->table('SipFinOpsDiscountCommitments as dc')
                ->join(
                    'SipIntegrationProduct as ip',
                    'dc.Platform',
                    '=',
                    'ip.BrandProductId'
                )
                ->select('dc.Platform', 'ip.ProductDescription')
                ->distinct()
                ->where('dc.ClientId', $clientId)
                ->get()
                ->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Fetch dropdown data based on the request parameters.
     *
     * @param Request $request
     * @return array
     */
    public function getDropDownData(int $clientId, mixed $platform, ?array $data = []): array
    {
        try {
            $results = DB::connection($this->sipConnection)
                ->table('SipFinOpsDiscountCommitments')
                ->select('AccountName', 'Family', 'Term')
                ->where('ClientId', $clientId)
                ->where('Platform', $platform)
                ->groupBy('AccountName', 'Family', 'Term')
                ->get();
            return [
                "Account" => $results->pluck('AccountName')->filter()->unique()->values()->all(),
                "Family" => $results->pluck('Family')->filter()->unique()->values()->all(),
                "Term" => $results->pluck('Term')->filter()->unique()->values()->all(),
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching DropDown Data: " . $e->getMessage());
        }
    }

    public function getScannedOn(int $clientId, mixed $platform, ?array $data = []): array
    {
        try {
            // Fetch the latest ScannedOn value using MAX aggregation and JOIN
            $result = DB::connection($this->sipConnection)
                ->table('SipFinOpsDiscountCommitments as dc')
                ->join('SipWorker as sw', 'dc.WorkerId', '=', 'sw.WorkerId')
                ->select(
                    DB::raw('MAX(dc.WorkerId) as MaxWorkerId'),
                    DB::raw('MAX(sw.StartTime) as ScannedOn')
                )
                ->where('dc.ClientId', $clientId)
                ->where('dc.Platform', $platform)
                ->first();
            return [
                'workerId' => $result->MaxWorkerId ?? null,
                'scannedOn' => $result->ScannedOn ?? null,
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching Scanned On: " . $e->getMessage());
        }
    }

    public function getMonitoringCardData(array $data): array
    {
        try {
            // Extract data from the payload
            $clientId = $data["clientId"];
            $platform = $data["platformId"];
            $accounts = $data["Account"];
            $family = $data["Family"];
            $term = $data["Term"];
            $scannedDate = $data["ScannedDate"];

            $isAzure = $this->isAzure($platform);
            
            // Start building the query
            $query = DB::connection($this->sipConnection)
                ->table('SipFinOpsDiscountCommitments')
                ->select(
                    DB::raw('SUM(SavingsAmount) AS SavingsOpportunities'),
                    DB::raw('AVG(Utilization) AS WeightedUtilization')
                )
                ->where('ScannedOn', $scannedDate)
                ->where('ClientId', $clientId)
                ->where('Platform', $platform);
            // Add conditions for Account if provided
            if (!empty($accounts)) {
                $query->whereIn('AccountName', (array)$accounts);
            }

            // Add conditions for Family if provided
            if (!empty($family)) {
                $query->whereIn('Family', (array)$family);
            }

            // Add conditions for Term if provided
            if (!empty($term)) {
                $query->whereIn('Term', (array)$term);
            }

            // Execute the query and fetch the result
            $result = $query->first();

            $res = [
                'Savings-Opportunities' => numberToShortString(
                    number_format((float) ($result?->SavingsOpportunities ?? 0), 1, '.', '')
                ),
                'Weighted-Utilization' => round($result?->WeightedUtilization ?? 0, 2),
            ];
            

            // If isAzure is true, remove the 'Weighted-Utilization' key
            if ($isAzure) {
                unset($res['Weighted-Utilization']);
            }

            return $res;
        } catch (\Exception $e) {
            throw new \Exception("Error fetching Monintoring card data: " . $e->getMessage());
        }
    }

    public function getCCMData(array $data): array
    {
        try {
            // Extract data from the payload
            $clientId = $data["clientId"];
            $platform = $data["platformId"];
            $accounts = $data["Account"];
            $families = $data["Family"];
            $terms = $data["Term"];
            $scannedDate = $data["ScannedDate"];
            $search = $data["SearchInput"];
            $perPage = getHelperFunctions()->getPerPage($data);

            // Define the columns to be selected and searched.
            $selectedColumns = CCMColumns::getDiscountCommitmentColumns();
            $searchColumns = CCMColumns::getDiscountCommitmentSearchColumns();

            // Get the sorting clause based on the provided sort payload.
            $sort = SortHandler::getSortClause(
                sortPayload: $data['Sort'],
                allowedColumns: $searchColumns,
                defaultColumn: 'SavingsAmount',
                defaultDirection: 'desc'
            );

            // Start building the query for SipFinOpsDiscountCommitments
            $query = DB::connection($this->sipConnection)
                ->table('SipFinOpsDiscountCommitments')
                ->select($selectedColumns)
                ->where([
                  ['ClientId', '=', $clientId],
                  ['Platform', '=', $platform],
                  ['ScannedOn', '=', $scannedDate],
                ]);

            /**
             * DROP DOWNS FILTERS FOR CCM DATA
             */
            $dropDownColumns = [
                'AccountName' => $accounts,
                'Family' => $families,
                'Term' => $terms,
            ];

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            // Apply Search filter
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
            throw new \Exception("Error fetching CCM data: " . $e->getMessage());
        }
    }

    public function ccmMetaData(int $id): array
    {
        try {
            // Fetch the 'MetaData' column from the 'SipFinOpsDiscountCommitments' table
            $metaData = DB::connection($this->sipConnection)
                ->table('SipFinOpsDiscountCommitments')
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
            throw new \Exception("Error fetching metadata: " . $e->getMessage());
        }
    }

    private function isAzure(string $platform)
    {
         $connectorName = DB::connection($this->sipConnection)->table('SipIntegrationProduct')
            ->where('BrandProductId', $platform)
            ->value('ProductDescription');

        return str_contains($connectorName, self::AZURE);
    }
}
