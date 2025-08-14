<?php

namespace App\Repository\CCM\Security;

use Illuminate\Support\Facades\DB;
use App\Repository\CCM\CCMColumns;
use App\Utils\SortHandler;


/**
 * @SuppressWarnings("php:S112")
 */
class ResourceOutcomesSecurityRepository extends SecurityRepository
{
    public function getMonitoringCardData(array $data): array
    {
        try {
            // Extract data from the payload
            $clientId = $data["clientId"];
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $securityRecomendationId = $data['SecurityRecommendationId'];
            $accounts = $data['Account'] ?? array();

           $query = DB::connection($this->sipConnection)
                ->table('SipAsecureSecurityResources as srs')
                ->selectRaw('COUNT(*) AS Total,
                            SUM(CASE WHEN srs.SecurityResourceOutcome = "Passed" THEN 1 ELSE 0 END) AS Passed,
                            SUM(CASE WHEN srs.SecurityResourceOutcome = "Failed" THEN 1 ELSE 0 END) AS Failed')
                ->where('srs.SecurityRecommendationId', $securityRecomendationId)
                ->where('srs.ScannedOn', $scannedOn)
                ->where('srs.ClientId', $clientId)
                ->where('srs.Platform', $platform);

            /**
             * DROP DOWNS FILTERS FOR CCM DATA
             */
            $dropDownColumns = [
                'srs.SecurityAccountId' => $accounts
            ];

            $query = $this->applyDropDownFilter($query, $dropDownColumns);
            $result = $query->first();

            // Modify the response format to match the expected API response
            return [
                'Total'  => $result->Total ?? 0,
                'Passed' => $result->Passed ?? 0,
                'Failed' => $result->Failed ?? 0,
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching Monintoring card data: " . $e->getMessage());
        }
    }

    /**
     * Fetches the title of a Security Recomendation based on its ID.
     *
     * @param array $data Input data containing the SecurityRecomendationId.
     * @return array Returns an array with the Security Recomendation title.
     */
    public function getSubModuleTitle(array $data): array
    {
        // Extract the SecurityRecomendationId from the input data
        $securityRecomendationId = $data['SecurityRecommendationId'];

        $result = DB::connection($this->sipConnection)
            ->table('SipAsecureSecurityRecommendations')
            ->where('SecurityRecommendationId', $securityRecomendationId)
            ->value('SecurityRecommendationTitle');

        // Format the response
        return [
            'title' => $result,
        ];
    }

    public function getCCMData(array $data): array
    {
        try {
            // Extract data from the payload
            $clientId = $data["clientId"];
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $cardFilterValue = $data['CardFilterValue'] ?? null;
            $securityRecomendationId = $data['SecurityRecommendationId'];
            $accounts = $data['Account'] ?? array();
            $search = $data["SearchInput"];
            $perPage = getHelperFunctions()->getPerPage($data);

            // Define the columns to be selected and searched.
            $selectedColumns = CCMColumns::getResourceOutcomesSecurityColumns();
            $searchColumns = CCMColumns::getResourceOutcomesSecuritySearchColumns();

            $isSortempty = (array_filter($data['Sort'], fn($value) => !is_null($value)));

            // Get the sorting clause based on the provided sort payload.
            $sort = SortHandler::getSortClause(
                sortPayload: $data['Sort'],
                allowedColumns: $selectedColumns,
                defaultColumn: 'srs.ItemTechId',
                defaultDirection: 'asc'
            );

            $query = DB::connection($this->sipConnection)
                ->table('SipAsecureSecurityResources as srs')
                ->select($selectedColumns)
                ->where([
                    ['srs.ClientId', '=', $clientId],
                    ['srs.Platform', '=', $platform],
                    ['srs.ScannedOn', '=', $scannedOn],
                    ['srs.SecurityRecommendationId', '=', $securityRecomendationId],
                ])
                ->when($cardFilterValue, function ($query) use ($cardFilterValue) {
                    return $query->where('srs.SecurityResourceOutcome', $cardFilterValue);
                });

            /**
             * DROP DOWNS FILTERS FOR CCM DATA
             */
            $dropDownColumns = [
                'srs.SecurityAccountId' => $accounts,
            ];

            $query = $this->applyDropDownFilter($query, $dropDownColumns);
            
            // Apply Search filter
            $query = $this->applySearchFilter($query, $search, $searchColumns);

            $result = $query->when(!empty($isSortempty), function ($q) use ($sort) {
                $this->applySorting($q, $sort);
            })
                ->when(empty($isSortempty), function ($q) {
                    $q->orderByRaw("FIELD(LOWER(srs.SecurityResourceOutcome), 'Failed', 'Passed')");
                })->paginate($perPage);

            // Format the response
            return [
                'data' => $result
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching CCM data: " . $e->getMessage());
        }
    }
}
