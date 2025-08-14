<?php

namespace App\Repository\CCM\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Repository\BaseRepository;
use App\Repository\CCM\CCMColumns;
use App\Utils\SortHandler;


/**
 * @SuppressWarnings("php:S112")
 */
class SecurityRepository extends BaseRepository
{
    const PRIORITY_CRITICAL = 'Critical';
    const PRIORITY_HIGH = 'High';
    const PRIORITY_MEDIUM = 'Medium';
    const PRIORITY_LOW = 'Low';
    const INFO = 'info';

    /**
     * Fetch platform dropdown data based on the parameters.
     * @return array
     */
    public function getPlatforms(int $clientId, ?array $data = []): array
    {
        try {
            return DB::connection($this->sipConnection)
                ->table('SipAsecureSecurityResources as asr')
                ->distinct()
                ->join('SipIntegrationProduct as ip', 'asr.Platform', '=', 'ip.BrandProductId')
                ->where('asr.ClientId', $clientId)
                ->select('asr.Platform', 'ip.ProductDescription')
                ->get()->toArray();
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
            $accounts = DB::connection($this->sipConnection)
                ->table('SipAsecureSecurityResources')
                ->distinct()
                ->whereNotNull('SecurityAccountName')
                ->where('SecurityAccountName', '!=', '')
                ->where('ClientId', $clientId)
                ->where('Platform', $platform)
                ->pluck('SecurityAccountName', 'SecurityAccountId');

            // Format Accounts
            $formattedAccounts = collect($accounts)->map(function ($accountName, $accountId) {
                return [
                    'AccountId' => $accountId,
                    'AccountName' => $accountName,
                ];
            })->values();

            // Fetch Categories
            $categories = DB::connection($this->sipConnection)
                ->table('SipAsecureSecurityCategories')
                ->whereNotNull('SecurityCategoryName')
                ->where('SecurityCategoryName', '!=', '')
                ->distinct()
                ->select('SecurityCategoryId as CategoryId', 'SecurityCategoryName as CategoryName')
                ->get();

            // Fetch Services
            $services = DB::connection($this->sipConnection)
                ->table('SipAsecureSecurityServices')
                ->whereNotNull('SecurityServiceName')
                ->where('SecurityServiceName', '!=', '')
                ->distinct()
                ->select('SecurityServiceId as ServiceId', 'SecurityServiceName as ServiceName')
                ->get();

            // API Response
            return [
                'Accounts' => $formattedAccounts,
                'Categories' => $categories,
                'Services' => $services,
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching DropDown Data: " . $e->getMessage());
        }
    }

    public function getScannedOn(int $clientId, mixed $platform, ?array $data = []): array
    {
        try {
            $scannedOn = DB::connection($this->sipConnection)
                ->table('SipAsecureSecurityResources')
                ->where('ClientId', $clientId)
                ->where('Platform', $platform)
                ->max('ScannedOn'); // Get the maximum ScannedOn value

            // Format API Response
            return [
                'scannedOn' => $scannedOn ?? null,
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching Scanned On: " . $e->getMessage());
        }
    }

    public function getMonitoringCardData(array $data): array
    {
        try {
            $clientId = $data['clientId'];
            $platformId = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $categoryIds = $data['Domain'] ?? [];
            $serviceIds = $data['Service'] ?? [];
            $accounts = $data['Account'] ?? [];

            // Start query and bindings
            $bindings = [$clientId, $platformId, $scannedOn];
            $whereClauses = [
                "srs.ClientId = ?",
                "srs.Platform = ?",
                "srs.ScannedOn = ?",
            ];

            // Optional filters
            if (!empty($categoryIds)) {
                $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
                $whereClauses[] = "sc.SecurityCategoryId IN ($placeholders)";
                $bindings = array_merge($bindings, $categoryIds);
            }

            if (!empty($serviceIds)) {
                $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
                $whereClauses[] = "srl.SecurityServiceId IN ($placeholders)";
                $bindings = array_merge($bindings, $serviceIds);
            }

            if (!empty($accounts)) {
                $placeholders = implode(',', array_fill(0, count($accounts), '?'));
                $whereClauses[] = "srs.SecurityAccountId IN ($placeholders)";
                $bindings = array_merge($bindings, $accounts);
            }

            $whereSQL = implode(" AND ", $whereClauses);

            $query = "
                WITH DetailedRows AS (
                    SELECT
                        sr.SecurityRecommendationPriority AS Priority,
                        sc.SecurityCategoryName AS Category,
                        srl.SecurityServiceName AS `Group`,
                        sr.SecurityRecommendationTitle AS Action,
                        COUNT(DISTINCT srs.SecurityResourceId) AS Resources
                    FROM SipAsecureSecurityRecommendations sr
                    JOIN SipAsecureSecurityRecommendationsCategoryLink sc
                        ON sr.SecurityRecommendationId = sc.SecurityRecommendationId
                    JOIN SipAsecureSecurityRecommendationsServicesLink srl
                        ON sr.SecurityRecommendationId = srl.SecurityRecommendationId
                    JOIN SipAsecureSecurityResources srs
                        ON sr.SecurityRecommendationId = srs.SecurityRecommendationId
                    WHERE $whereSQL
                    GROUP BY
                        sr.SecurityRecommendationPriority,
                        sc.SecurityCategoryName,
                        srl.SecurityServiceName,
                        sr.SecurityRecommendationTitle
                )
                SELECT
                    (
                        SUM(CASE WHEN Priority = 'critical' THEN 1 ELSE 0 END) +
                        SUM(CASE WHEN Priority = 'high' THEN 1 ELSE 0 END) +
                        SUM(CASE WHEN Priority = 'medium' THEN 1 ELSE 0 END) +
                        SUM(CASE WHEN Priority = 'low' THEN 1 ELSE 0 END)
                    ) AS Total,
                    SUM(CASE WHEN Priority = 'critical' THEN 1 ELSE 0 END) AS Critical,
                    SUM(CASE WHEN Priority = 'high' THEN 1 ELSE 0 END) AS High,
                    SUM(CASE WHEN Priority = 'medium' THEN 1 ELSE 0 END) AS Medium,
                    SUM(CASE WHEN Priority = 'low' THEN 1 ELSE 0 END) AS Low
                FROM DetailedRows;
            ";

            $result = DB::connection($this->sipConnection)->selectOne($query, $bindings);

            return [
                'Total' => (int) ($result?->Total ?? 0),
                'Critical' => (int) ($result?->Critical ?? 0),
                'High' => (int) ($result?->High ?? 0),
                'Medium' => (int) ($result?->Medium ?? 0),
                'Low' => (int) ($result?->Low ?? 0),
            ];
        } catch (\Exception $e) {
            throw new \Exception("Failed to fetch monitoring card data: " . $e->getMessage());
        }
    }

    public function getCCMData(array $data): array
    {
        try {
            // Extract data from the payload
            $clientId = $data["clientId"];
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $cardFilterValue = $data['CardFilterValue'] ?? null;
            $accounts = $data['Account'] ?? array();
            $categories = $data['Domain'] ?? array();
            $services = $data['Service'] ?? array();
            $search = $data["SearchInput"];
            $perPage = getHelperFunctions()->getPerPage($data);

            $dropDownColumns = [
                'srs.SecurityAccountId' => $accounts,
                'sc.SecurityCategoryId' => $categories,
                'srl.SecurityServiceId' => $services,
            ];

            // Define the columns to be selected.
            $selectedColumns = CCMColumns::getSecurityColumns();
            $searchColumns = CCMColumns::getSecuritySearchColumns();

            $isSortempty = (array_filter($data['Sort'], fn($value) => !is_null($value)));

            // Get the sorting clause based on the provided sort payload.
            $sort = SortHandler::getSortClause(
                sortPayload: $data['Sort'],
                allowedColumns: $searchColumns,
                defaultColumn: 'sr.SecurityRecommendationPriority',
                defaultDirection: 'asc'
            );

            $baseQuery = DB::connection($this->sipConnection)
                ->table('SipAsecureSecurityRecommendations as sr')
                ->join(
                    'SipAsecureSecurityRecommendationsCategoryLink as sc',
                    'sr.SecurityRecommendationId',
                    '=',
                    'sc.SecurityRecommendationId'
                )
                ->join(
                    'SipAsecureSecurityRecommendationsServicesLink as srl',
                    'sr.SecurityRecommendationId',
                    '=',
                    'srl.SecurityRecommendationId'
                )
                ->join(
                    'SipAsecureSecurityResources as srs',
                    'sr.SecurityRecommendationId',
                    '=',
                    'srs.SecurityRecommendationId'
                )->where([
                    ['srs.ClientId', '=', $clientId],
                    ['srs.Platform', '=', $platform],
                    ['srs.ScannedOn', '=', $scannedOn],
                    ['sr.SecurityRecommendationPriority', '<>', self::INFO],
                ]);

                // Apply drop-down filters
                $baseQuery = $this->applyDropDownFilter($baseQuery, $dropDownColumns);

                $baseQuery =  $baseQuery->selectRaw(implode(', ', $selectedColumns))
                ->when($cardFilterValue, function ($query) use ($cardFilterValue) {
                    return $query->where('sr.SecurityRecommendationPriority', $cardFilterValue);
                })
                ->groupBy(
                    'sr.SecurityRecommendationId',
                    'sr.SecurityRecommendationPriority',
                    'sc.SecurityCategoryName',
                    'srl.SecurityServiceName',
                    'sr.SecurityRecommendationTitle'
                );

            $query = DB::connection($this->sipConnection)->table(DB::raw("({$baseQuery->toSql()}) as sub"))
                ->mergeBindings($baseQuery);

            // Apply search filter if a search term is provided.
            $query = $this->applySearchFilter($query, $search, $searchColumns);

            // Apply Sorting and get result
            $results = $query->when(!empty($isSortempty), function ($q) use ($sort) {
                $this->applySorting($q, $sort);
            })
                ->when(empty($isSortempty), function ($q) {
                    $q->orderByRaw("FIELD(LOWER(Priority), 'critical', 'high', 'medium', 'low')");
                })->paginate($perPage);


            // Format API Response
            return [
                'data' => $results
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching CCM data: " . $e->getMessage());
        }
    }
}
