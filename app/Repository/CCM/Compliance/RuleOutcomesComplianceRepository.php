<?php

namespace App\Repository\CCM\Compliance;

use Illuminate\Support\Facades\DB;
use App\Repository\CCM\Compliance\ComplianceRepository;
use App\Utils\SortHandler;
use App\Repository\CCM\CCMColumns;


/**
 * @SuppressWarnings("php:S112")
 * RuleOutcomesComplianceRepository handles operations related to compliance rule outcomes.
 * This class extends the base ComplianceRepository and provides methods for fetching monitoring data,
 * compliance control titles, and paginated compliance data with search functionality.
 */
class RuleOutcomesComplianceRepository extends ComplianceRepository
{
    /**
     * Fetches the title of a compliance control based on its ID.
     *
     * @param array $data Input data containing the ComplianceControlId.
     * @return array Returns an array with the compliance control title.
     */
    public function getSubModuleTitle(array $data): array
    {
        // Extract the ComplianceControlId from the input data
        $complianceControlId = $data['ComplianceControlId'];

        $title = DB::connection($this->sipConnection)
            ->table('SipAsecureComplianceControl')
            ->where('ComplianceControlId', $complianceControlId)
            ->pluck('ComplianceControlName')
            ->toArray();

        return [
            "title" => $title
        ];
    }

    /**
     * Fetches monitoring card data for compliance rule outcomes.
     *
     * @param array $data Input data containing clientId, platformId, ScannedDate, ComplianceControlId, and ComplianceResourceAccountId.
     * @return array Returns aggregated data such as total rules, passed/failed counts, and priority-based counts.
     * @throws \Exception If an error occurs during the query execution.
     */
    public function getMonitoringCardData(array $data): array
    {
        try {
            // Extract required parameters from the input array
            $clientId = $data['clientId'];
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $complianceControlId = $data['ComplianceControlId'];
            $complianceResourceAccountId = $data['ComplianceResourceAccountId'];

            $result = DB::connection($this->sipConnection)
                ->table('SipAsecureComplianceClientRuleStatus as ccrs')
                ->join(
                    'SipAsecureComplianceRules as cr',
                    'cr.ComplianceRulesId',
                    '=',
                    'ccrs.ComplianceRulesId'
                )
                ->select(
                    DB::raw(
                        "SUM(CASE WHEN ccrs.ComplianceRuleStatus IN ('Passed', 'Failed') THEN 1 ELSE 0 END) AS Total"
                    ),
                    DB::raw(
                        "SUM(CASE WHEN ccrs.ComplianceRuleStatus = 'Passed' THEN 1 ELSE 0 END) AS Passed"
                    ),
                    DB::raw(
                        "SUM(CASE WHEN ccrs.ComplianceRuleStatus = 'Failed' THEN 1 ELSE 0 END) AS Failed"
                    ),
                    DB::raw(
                        "SUM(CASE WHEN cr.ComplianceRulePriority = 'Critical' THEN 1 ELSE 0 END) AS Critical"
                    ),
                    DB::raw(
                        "SUM(CASE WHEN cr.ComplianceRulePriority = 'High' THEN 1 ELSE 0 END) AS High"
                    ),
                    DB::raw(
                        "SUM(CASE WHEN cr.ComplianceRulePriority = 'Medium' THEN 1 ELSE 0 END) AS Medium"
                    ),
                    DB::raw(
                        "SUM(CASE WHEN cr.ComplianceRulePriority = 'Low' THEN 1 ELSE 0 END) AS Low"
                    )
                )
                ->where('ccrs.ClientId', $clientId)
                ->where('ccrs.ComplianceResourceAccountId', $complianceResourceAccountId)
                ->where('ccrs.Platform', $platform)
                ->where('ccrs.ScannedOn', $scannedOn)
                ->where('ccrs.ComplianceControlId', $complianceControlId)
                ->get();

            // Format the response
            return [
                'Total' => $result[0]->Total,
                'Passed' => $result[0]->Passed,
                'Failed' => $result[0]->Failed,
                'Critical' => $result[0]->Critical,
                'High' => $result[0]->High,
                'Medium' => $result[0]->Medium,
                'Low' => $result[0]->Low,
            ];
        } catch (\Exception $e) {
            throw new \Exception(
                "An error occurred while fetching Monitoring data for Rule Outcomes: " .
                    $e->getMessage()
            );
        }
    }

    /**
     * Fetches paginated compliance data with optional search functionality.
     *
     * @param array $data Input data containing clientId, platformId, ScannedDate, complianceControlId,
     *                    complianceResourceAccountId, SearchInput, and pagination details.
     * @return array Returns paginated compliance data with rule names, priorities, statuses, and IDs.
     * @throws \Exception If an error occurs during the query execution.
     */
    public function getCCMData(array $data): array
    {
        try {
            // Extract required parameters from the input array
            $clientId = $data['clientId'];
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $cardFilterValue = $data['CardFilterValue'] ?? null;
            $priorityFilterValue = $data['PriorityFilterValue'] ?? null;
            $complianceControlId = $data['ComplianceControlId'];
            $complianceResourceAccountId = $data['ComplianceResourceAccountId'];
            $search = $data["SearchInput"];
            $perPage = getHelperFunctions()->getPerPage($data);

             // Define the columns to be selected and searched.
             $selectedColumns = CCMColumns::getRuleOutcomesComplianceColumns();
             $searchColumns = CCMColumns::getRuleOutcomesComplianceSearchColumns();

             $isSortempty = (array_filter($data['Sort'], fn($value) => !is_null($value)));

            // Get the sorting clause based on the provided sort payload.
            $sort = SortHandler::getSortClause(
                sortPayload: $data['Sort'],
                allowedColumns: $selectedColumns,
                defaultColumn: 'ccrs.ComplianceRulesId',
                defaultDirection: 'asc'
            );

            // Build the base query
            $query = DB::connection($this->sipConnection)
                ->table('SipAsecureComplianceClientRuleStatus as ccrs')
                ->join(
                    'SipAsecureComplianceRules as cr',
                    'ccrs.ComplianceRulesId',
                    '=',
                    'cr.ComplianceRulesId'
                )
                ->where([
                    ['ccrs.ClientId', '=', $clientId],
                    ['ccrs.Platform', '=', $platform],
                    ['ccrs.ScannedOn', '=', $scannedOn],
                    ['ccrs.ComplianceControlId', '=', $complianceControlId],
                    ['ccrs.ComplianceResourceAccountId', '=', $complianceResourceAccountId],
                ])
                ->when($cardFilterValue, function ($query) use ($cardFilterValue) {
                    return $query->where('ccrs.ComplianceRuleStatus', $cardFilterValue);
                })
                ->when($priorityFilterValue, function ($query) use ($priorityFilterValue) {
                    return $query->where('cr.ComplianceRulePriority', $priorityFilterValue);
                })
                ->select($selectedColumns);

            // Apply search filter if a search term is provided
            $query = $this->applySearchFilter($query, $search, $searchColumns);

            // Apply sorting based on the provided sort clause.
            $query = $this->applySorting($query, $sort);

            $result = $query->when(!empty($isSortempty), function ($q) use ($sort) {
                $this->applySorting($q, $sort);
            })
                ->when(empty($isSortempty), function ($q) {
                    $q->orderByRaw("FIELD(LOWER(cr.ComplianceRulePriority), 'Critical', 'High', 'Medium', 'Low')");
                })->paginate($perPage);

            // Return the result as an array
            return [
                'data' => $result,
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
