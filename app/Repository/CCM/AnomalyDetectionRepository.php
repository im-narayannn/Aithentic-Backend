<?php

namespace App\Repository\CCM;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Repository\BaseRepository;

/**
 * @SuppressWarnings("php:S112")
 */
class AnomalyDetectionRepository extends BaseRepository
{
    protected array $searchColumns = [];
    /**
     * Default time interval (in minutes) for anomaly detection calculations.
     * This value is used when no specific interval is provided.
     */
    protected const DEFAULT_INTERVAL = 30;

    /**
     * Default sensitivity factor for detecting anomalies.
     * A higher value makes the detection less sensitive, while a lower value makes it more sensitive.
     */
    protected const DEFAULT_SENSITIVITY_FACTOR = "Medium";

    public function __construct()
    {
        $this->searchColumns = [
            'Group',
            'Product',
            'Date',
            'Account',
            'Region',
            DB::raw('ROUND(ActualSpend * 2, 0) / 2'),
            DB::raw('ROUND(ExpectedSpend * 2, 0) / 2'),
            DB::raw('ROUND(Impact * 2, 0) / 2'),
        ];
    }

    /**
     * Fetch platform dropdown data based on the parameters.
     * @return array
     */
    public function getPlatforms(int $clientId, ?array $data = []): array
    {
        try {
            $lookBackPeriod = $data['lookBackPeriod'] ?? self::DEFAULT_INTERVAL;
            $table = 'FinopsAnomaly' . $lookBackPeriod . 'Days';

            return DB::connection($this->dwhConnection)
                ->table($table)
                ->where('ClientId', $clientId)
                ->select('Platform')  // Select both Platform and ProductDescription
                ->distinct()  // Ensure uniqueness
                ->get()
                ->map(function ($item) {
                    return [
                        'Platform' => $item->Platform,
                        'ProductDescription' => $item->Platform
                    ];
                })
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
            $lookBackPeriod = $data['lookBackPeriod'] ?? self::DEFAULT_INTERVAL;
            $table = 'FinopsAnomaly' . $lookBackPeriod . 'Days';

            $results = DB::connection($this->dwhConnection)
                ->table($table)
                ->selectRaw('DISTINCT Account AS Accounts, `Group` AS `Groups`')
                ->where('ClientId', $clientId)
                ->where('Platform', $platform)
                ->get();

            return [
                "Accounts" => $results->pluck('Accounts')->filter()->unique()->values()->all(),
                "Groups" => $results->pluck('Groups')->filter()->unique()->values()->all()
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching DropDown Data: " . $e->getMessage());
        }
    }

    public function getScannedOn(int $clientId, mixed $platform, ?array $data = []): array
    {
        try {
            $lookBackPeriod = $data['lookBackPeriod'] ?? self::DEFAULT_INTERVAL;
            $table = 'FinopsAnomaly' . $lookBackPeriod . 'Days';

            // Fetch the latest ScannedOn value using MAX aggregation
            $scannedOn = DB::connection($this->dwhConnection)
                ->table($table)
                ->select(DB::raw('MAX(ScannedOn) as ScannedOn'))
                ->where('ClientId', $clientId)
                ->where('Platform', $platform)
                ->value('ScannedOn');
            return [
                'scannedOn' => $scannedOn,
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
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $accounts = $data['Account'] ?? array();
            $groups = $data['Group'] ?? array();
            $sensitivity = $data['Sensitivity'] ?? [self::DEFAULT_SENSITIVITY_FACTOR];
            $lookBackPeriod = $data['lookBackPeriod'] ?? self::DEFAULT_INTERVAL;

            $table = 'FinopsAnomalyCounter' . $lookBackPeriod . 'Days';

            // Calculate Actual Spend
            $query = DB::connection($this->dwhConnection)
                ->table($table)
                ->selectRaw('
                    SUM(ActualSpend) AS ActualSpend,
                    SUM(ExpectedSpend) AS ExpectedSpend,
                    SUM(ImpactSpend) AS Total
                ')
                ->where('ClientId', $clientId)
                ->where('ScannedOn', $scannedOn)
                ->where('Platform', $platform);
            /**
             * DROP DOWNS FILTERS FOR CCM DATA
             */
            $dropDownColumns = [
                'Account' => $accounts,
                'Group' => $groups,
                'Sensitivity' => $sensitivity,
            ];

            $query = $this->applyDropDownFilter($query, $dropDownColumns);
            // Execute the query and fetch the result
            $data = $query->first();


            // Return the result as an array
            return [
                'Total-Impact' => $data->Total,
                'Actual-Spend' => $data->ActualSpend,
                'Expected-Spend' => $data->ExpectedSpend
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching Monintoring card data: " . $e->getMessage());
        }
    }

    public function getCCMData(array $data): array
    {
        try {
            $sortRequest = $data['Sort'] ?? [];
            $sort = getSorting($sortRequest, 'Impacts', 'desc');
            // Extract data from the payload
            $clientId = $data["clientId"];
            $platform = $data['platformId'];
            $scannedOn = $data['ScannedDate'];
            $accounts = $data['Account'] ?? array();
            $groups = $data['Group'] ?? array();
            $sensitivity = $data['Sensitivity'] ?? [self::DEFAULT_SENSITIVITY_FACTOR];
            $lookBackPeriod = $data['lookBackPeriod'] ?? self::DEFAULT_INTERVAL;
            $search = $data["SearchInput"];
            $perPage = getHelperFunctions()->getPerPage($data);

            $table = 'FinopsAnomaly' . $lookBackPeriod . 'Days';

            // Fetch max date
            $query = DB::connection($this->dwhConnection)
                ->table($table)
                ->select([
                    'Group AS Groups',
                    'Product AS Products',
                    'Date AS Dates',
                    'Account AS Account',
                    'Region AS Region',
                    DB::raw('ROUND(ActualSpend * 2, 0) / 2 AS ActualSpends'),
                    DB::raw('ROUND(ExpectedSpend * 2, 0) / 2 AS ExpectedSpends'),
                    DB::raw('ROUND(Impact * 2, 0) / 2 AS Impacts'),
                    'ItemTechId',
                    'AnomalyType'
                ])
                ->where('ClientId', $clientId)
                ->where('ScannedOn', $scannedOn)
                ->where('Platform', $platform);

            /**
             * DROP DOWNS FILTERS FOR CCM DATA
             */
            $dropDownColumns = [
                'Account' => $accounts,
                'Group' => $groups,
                'Sensitivity' => $sensitivity,
            ];

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            // Apply Search filter
            $query = $this->applySearchFilter($query, $search, $this->searchColumns);

            // Execute the query and fetch the result
            $result = $query->orderBy($sort['Column'], $sort['Value'])->paginate($perPage);

            // Return the result as an array
            return [
                'data' => $result,
            ];
        } catch (\Exception $e) {
            throw new \Exception("Error fetching CCM data: " . $e->getMessage());
        }
    }
}
