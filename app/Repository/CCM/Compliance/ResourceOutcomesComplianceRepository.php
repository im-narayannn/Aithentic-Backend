<?php

namespace App\Repository\CCM\Compliance;

use Illuminate\Support\Facades\DB;
use App\Repository\CCM\Compliance\ComplianceRepository;
use App\Utils\SortHandler;
use App\Repository\CCM\CCMColumns;


/**
 * @SuppressWarnings("php:S112")
 * !Compliance Sub Module 2
 *
 * This class extends the `ComplianceRepository` and provides specific methods for handling compliance-related data.
 * It includes methods to fetch monitoring card data and CCM (Cloud Compliance Management) data.
 */
class ResourceOutcomesComplianceRepository extends ComplianceRepository
{
    /**
     * Fetches monitoring card data for compliance resource outcomes.
     *
     * @param array $data Input data containing clientId, platformId, ScannedDate,
     *                    complianceRulesId, and complianceResourceAccountId.
     * @return array Returns an array containing total count, passes, and failures.
     * @throws \Exception If an error occurs during the query execution.
     */
    public function getMonitoringCardData(array $data): array
    {
        try {
            // Extract required parameters from the input array
            $clientId = $data['clientId'];
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $complianceRulesId = $data['ComplianceRulesId'];
            $complianceResourceAccountId = $data['ComplianceResourceAccountId'];

            // Execute the query using Laravel's Query Builder
            $result = DB::connection($this->sipConnection)
                ->table('SipAsecureComplianceResources as fcrs')
                ->select(
                    DB::raw('COUNT(*) AS TotalCount'),
                    DB::raw(
                        "SUM(CASE WHEN fcrs.ComplianceResourceOutcome = 'passed' " .
                            "THEN 1 ELSE 0 END) AS TotalPass"
                    ),
                    DB::raw(
                        "SUM(CASE WHEN fcrs.ComplianceResourceOutcome = 'failed' " .
                            "THEN 1 ELSE 0 END) AS TotalFail"
                    )
                )
                ->where('fcrs.ClientId', $clientId)
                ->where('fcrs.Platform', $platform)
                ->where('fcrs.ScannedOn', $scannedOn)
                ->where('fcrs.ComplianceRulesId', $complianceRulesId)
                ->where('fcrs.ComplianceResourceAccountId', $complianceResourceAccountId)
                ->get();

            // Format the response
            return [
                'Total' => $result[0]->TotalCount,
                'Passed' => $result[0]->TotalPass,
                'Failed' => $result[0]->TotalFail,
            ];
        } catch (\Exception $e) {
            throw new \Exception(
                "An error occurred while fetching Monitoring data for Resource Outcomes: " .
                    $e->getMessage()
            );
        }
    }

    /**
     * Fetches CCM (Cloud Compliance Management) data for compliance resources.
     *
     * @param array $data Input data containing clientId, platformId, complianceRulesId,
     *                    ScannedDate, SearchInput, and pagination details.
     * @return array Returns an array containing paginated data.
     * @throws \Exception If an error occurs during the query execution.
     */
    public function getCCMData(array $data): array
    {
        try {
            // Extract required parameters from the input array
            $clientId = $data['clientId'];
            $platform = $data['platformId'];
            $complianceRulesId = $data['ComplianceRulesId'];
            $scannedOn = $data['ScannedDate'];
            $cardFilterValue = $data['CardFilterValue'] ?? null;
            $search = $data["SearchInput"];
            $complianceResourceAccountId = $data['ComplianceResourceAccountId'];
            $perPage = getHelperFunctions()->getPerPage($data);

            // Define the columns to be selected and searched.
            $selectedColumns = CCMColumns::getResourceOutcomesComplianceColumns();
            $searchColumns = CCMColumns::getResourceOutcomesComplianceSearchColumns();
            $isSortempty = (array_filter($data['Sort'], fn($value) => !is_null($value)));
            // Get the sorting clause based on the provided sort payload.
            $sort = SortHandler::getSortClause(
                sortPayload: $data['Sort'],
                allowedColumns: $selectedColumns,
                defaultColumn: 'fcr.ComplianceResourceOutcome',
                defaultDirection: 'asc'
            );

            // Build the query using Laravel Query Builder
            $query = DB::connection($this->sipConnection)
                ->table('SipAsecureComplianceResources as fcr')
                ->where([
                    ['fcr.ClientId', '=', $clientId],
                    ['fcr.Platform', '=', $platform],
                    ['fcr.ScannedOn', '=', $scannedOn],
                    ['fcr.ComplianceRulesId', '=', $complianceRulesId],
                    ['fcr.ComplianceResourceAccountId', '=', $complianceResourceAccountId],
                ])
                ->when($cardFilterValue, function ($query) use ($cardFilterValue) {
                    return $query->where('fcr.ComplianceResourceOutcome', $cardFilterValue);
                })
                ->select($selectedColumns);

            // Apply search filter if a search input is provided
            $query = $this->applySearchFilter($query, $search, $searchColumns);

            // Apply sorting based on the provided sort clause.
            $query = $this->applySorting($query, $sort);

            $result = $query->when(!empty($isSortempty), function ($q) use ($sort) {
                $this->applySorting($q, $sort);
            })
                ->when(empty($isSortempty), function ($q) {
                    $q->orderByRaw("FIELD(LOWER(fcr.ComplianceResourceOutcome), 'Failed', 'Passed')");
                })->paginate($perPage);

            return [
                'data' => $result,
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
