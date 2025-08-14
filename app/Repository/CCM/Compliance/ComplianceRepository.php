<?php

namespace App\Repository\CCM\Compliance;

use App\Repository\CCM\CCMColumns;
use Illuminate\Support\Facades\DB;
use App\Repository\BaseRepository;
use App\Utils\SortHandler;

/**
 * ComplianceRepository handles database operations related to compliance data.
 * It provides methods for fetching dropdown data, scanned-on dates, monitoring card data,
 * and paginated compliance data with filters and search functionality.
 *
 * @SuppressWarnings("php:S112")
 */
class ComplianceRepository extends BaseRepository
{
    /**
     * Name of the main compliance table in the database.
     * @var string
     */
    protected $complianceTableName = "SipFinOpsComplianceResources";

    /**
     * Alias for the main compliance table in queries.
     * @var string
     */
    protected $complianceTableNameAlias = "SipFinOpsComplianceResources as fcr";

    /**
     * Fetch platform dropdown data based on the client ID.
     *
     * @param int $clientId The ID of the client.
     * @param array|null $data Optional additional data (not used in this method).
     * @return array An array of platforms with their descriptions.
     * @throws \Exception If an error occurs during the database query.
     */
    public function getPlatforms(int $clientId, ?array $data = []): array
    {
        try {
            // Query to fetch distinct platforms and their descriptions for the given client ID.
            return DB::connection($this->sipConnection)
                ->table('SipAsecureComplianceClientControlStatus as ccs')
                ->join(
                    'SipIntegrationProduct as ip',
                    'ccs.Platform',
                    '=',
                    'ip.BrandProductId'
                )
                ->select('ccs.Platform', 'ip.ProductDescription')
                ->distinct()
                ->where('ccs.ClientId', $clientId)
                ->get()
                ->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Fetch dropdown data (accounts, standards, and results) based on the request parameters.
     *
     * @param int $clientId The ID of the client.
     * @param mixed $platform The platform ID or name.
     * @param array|null $data Optional additional data containing the scanned-on date.
     * @return array An array containing accounts, standards, and results.
     * @throws \Exception If an error occurs during the database query.
     */
    public function getDropDownData(int $clientId, mixed $platform, ?array $data = []): array
    {
        try {
            // Extract the scanned-on date from the input data.
            $scannedOn = $data['scannedOn'];

            // Query 1: Fetch distinct Account values for the given client, platform, and scanned-on date.
            $accounts = DB::connection($this->sipConnection)->table('SipAsecureComplianceResources')
                ->select(
                    'ComplianceResourceAccountId as AccountId',
                    'ComplianceResourceAccountName as AccountName'
                )
                ->where('ClientId', $clientId)
                ->where('Platform', $platform)
                ->where('ScannedOn', $scannedOn)
                ->whereNotNull('ComplianceResourceAccountId')
                ->distinct()
                ->get();
                
            // Query 2: Fetch distinct StandardName and StandardId values.
            $standards = DB::connection($this->sipConnection)->table('SipAsecureComplianceStandard')
                ->select(
                    'ComplianceStandardName as StandardName',
                    'ComplianceStandardId as StandardId'
                )
                ->distinct()
                ->get();

            // Query 3: Fetch distinct ComplianceResourceOutcome values for the given client, platform, and scanned-on date.
            $result = DB::connection($this->sipConnection)->table('SipAsecureComplianceClientControlStatus')
                ->select('ComplianceControlStatus as Result')
                ->where('ClientId', $clientId)
                ->where('Platform', $platform)
                ->where('ScannedOn', $scannedOn)
                ->distinct()
                ->pluck('Result');

            // Return the unified API response containing accounts, standards, and results.
            return [
                'accounts' => $accounts,
                'standards' => $standards,
                'result' => $result,
            ];
        } catch (\Exception $e) {
            throw new \Exception(
                "An error occurred while fetching dropdown data: " . $e->getMessage()
            );
        }
    }

    /**
     * Fetch the latest Scanned On date for a given client and platform.
     *
     * @param int $clientId The ID of the client.
     * @param mixed $platform The platform ID or name.
     * @param array|null $data Optional additional data (not used in this method).
     * @return array An array containing the latest Scanned On date.
     * @throws \Exception If an error occurs during the database query.
     */
    public function getScannedOn(int $clientId, mixed $platform, ?array $data = []): array
    {
        try {
            return [
                'scannedOn' => DB::connection($this->sipConnection)
                    ->table('SipAsecureComplianceResources')
                    ->where([
                        ['ClientId', '=', $clientId],
                        ['Platform', '=', $platform],
                    ])
                    ->max('ScannedOn'),
            ];
        } catch (\Exception $e) {
            throw new \Exception(
                "An error occurred while fetching Scanned On data: " . $e->getMessage()
            );
        }
    }

    /**
     * Fetch monitoring card data (total, passed, failed counts) based on the input parameters.
     *
     * @param array $data Input data containing clientId, platformId, ScannedDate, StandardId, and AccountId.
     * @return array An array containing total, passed, and failed counts.
     * @throws \Exception If an error occurs during the database query.
     */
    public function getMonitoringCardData(array $data): array
    {
        try {
            // Extract required parameters from the input array.
            $clientId = $data['clientId'];
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $complianceStandardId = $data['StandardId'];
            $complianceResourceAccountId = $data['AccountId'];

            // Build the base query to calculate total, passed, and failed counts.
            $query = DB::connection($this->sipConnection)
                ->table('SipAsecureComplianceClientControlStatus AS ccs')
                ->select(
                    DB::raw('COUNT(*) AS Total'),
                    DB::raw(
                        "SUM(CASE WHEN ccs.ComplianceControlStatus = 'Passed' THEN 1 ELSE 0 END) AS Passed"
                    ),
                    DB::raw(
                        "SUM(CASE WHEN ccs.ComplianceControlStatus = 'Failed' THEN 1 ELSE 0 END) AS Failed"
                    )
                )
                ->where('ccs.ClientId', $clientId)
                ->where('ccs.Platform', $platform)
                ->where('ccs.ScannedOn', $scannedOn);

            // Apply filtering based on StandardId if it is not empty.
            if (!empty($complianceStandardId)) {
                $query->whereIn('ccs.ComplianceStandardId', $complianceStandardId);
            }

            // Apply filtering based on AccountId if it is not empty.
            if (!empty($complianceResourceAccountId)) {
                $query->whereIn('ccs.ComplianceResourceAccountId', $complianceResourceAccountId);
            }

            // Execute the query and fetch the result.
            $result = $query->get();

            // Format the response
            return [
                'Total' => $result[0]->Total,
                'Passed' => $result[0]->Passed,
                'Failed' => $result[0]->Failed,
            ];
        } catch (\Exception $e) {
            throw new \Exception(
                "An error occurred while fetching Monitoring data: " . $e->getMessage()
            );
        }
    }

    /**
     * Fetch paginated compliance data with optional filters and search functionality.
     *
     * @param array $data Input data containing clientId, platformId, ScannedDate, StandardId, AccountId, ResultId,
     *                    SearchInput, and pagination details.
     * @return array An array containing paginated compliance data.
     * @throws \Exception If an error occurs during the database query.
     */
    public function getCCMData(array $data): array
    {
        try {
            // Extract required parameters from the input array.
            $clientId = $data['clientId'];
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $cardFilterValue = $data['CardFilterValue'] ?? null;
            $complianceStandardId = $data['StandardId'];
            $complianceResourceAccountId = $data['AccountId'];
            $complianceResourceResultId = $data['ResultId'];
            $search = $data["SearchInput"];
            $perPage = getHelperFunctions()->getPerPage($data);

            // Define the columns to be selected and searched.
            $selectedColumns = CCMColumns::getComplianceColumns();
            $searchColumns = CCMColumns::getComplianceSearchColumns();

            // Get the sorting clause based on the provided sort payload.
            $sort = SortHandler::getSortClause(
                sortPayload: $data['Sort'],
                allowedColumns: $selectedColumns,
                defaultColumn: 'cs.ComplianceStandardName',
                defaultDirection: 'desc'
            );

            // Build the base query to fetch compliance data.
            $query = DB::connection($this->sipConnection)
                ->table('SipAsecureComplianceClientControlStatus AS ccs')
                ->join(
                    'SipAsecureComplianceControl AS cc',
                    'ccs.ComplianceControlId',
                    '=',
                    'cc.ComplianceControlId'
                )
                ->join(
                    'SipAsecureComplianceStandard AS cs',
                    'ccs.ComplianceStandardId',
                    '=',
                    'cs.ComplianceStandardId'
                )
                ->select($selectedColumns)
                ->where([
                    ['ccs.ClientId', '=', $clientId],
                    ['ccs.Platform', '=', $platform],
                    ['ccs.ScannedOn', '=', $scannedOn],
                ])
                ->when($cardFilterValue, function ($query) use ($cardFilterValue) {
                    return $query->where('ccs.ComplianceControlStatus', $cardFilterValue);
                });

            /**
             * DROP DOWNS FILTERS FOR CCM DATA
             */
            $dropDownColumns = [
                'ccs.ComplianceStandardId' => $complianceStandardId,
                'ccs.ComplianceResourceAccountId' => $complianceResourceAccountId,
                'ccs.ComplianceControlStatus' => $complianceResourceResultId,
            ];

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            // Apply search filter if a search term is provided.
            $query = $this->applySearchFilter($query, $search, $searchColumns);

            // Apply sorting based on the provided sort clause.
            $query = $this->applySorting($query, $sort);

            // Paginate the results based on the per-page limit.
            $result = $query->paginate($perPage);

            return [
                'data' => $result,
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
