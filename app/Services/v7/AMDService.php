<?php

namespace App\Services\v7;

use App\Models\Technology\ItemTech;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @SuppressWarnings("php:S112")
 */
class AMDService {

    /**
     * @var string
     */
    protected $conn = 'mysql_dwh';

    /**
     * @var integer
     */
    protected $clientId;

    public function __construct() {
        $this->clientId = (auth('api')->user()) ? auth('api')->user()->userClientLink->ClientId : '';
    }

    public function getAssetsMatchingSummary() {
        try {
            return DB::connection($this->conn)->table('AMDOverallSummary')
                ->where('ClientId', $this->clientId)
                ->select('TotalAssets', 'TotalSources', 'TotalUnmatches', 'TotalMatches')
                ->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getAssetsComparisonSummary() {
        try {
            $unmatchesSummary = DB::connection($this->conn)->table('AMDUnmatchesSummary')
            ->where('ClientId', $this->clientId)
                ->select('SourceName', 'NoOfUnmatches')
                ->get();

            $matchesSummary = DB::connection($this->conn)->table('AMDMatchesSummary')
            ->where('ClientId', $this->clientId)
                ->select('NoOfMatches')
                ->get();

            $totalCounts = DB::connection($this->conn)->table('AMDSourcesSummary')
            ->where('ClientId', $this->clientId)
                ->pluck('TotalAssets', 'SourceName')
                ->toArray();
            $totalCounts = array_change_key_case($totalCounts, CASE_LOWER);

            $totalCounts = array_change_key_case($totalCounts, CASE_LOWER);

            $chartData = [];
            $xValues = [];
            foreach ($unmatchesSummary as $unmatches) {
                $sourceName = strtolower($unmatches->SourceName);
                $xValues[] = $unmatches->SourceName;
                $chartData[] = [
                    'x' => $unmatches->SourceName,
                    'name' => $unmatches->SourceName . ' Unmatched Assets: ' . $unmatches->NoOfUnmatches,
                    'value' => $totalCounts[$sourceName] ?? 0
                ];
            }

            if (count($matchesSummary)) {
                $xForMatches = implode('&', $xValues);
                $chartData[] = [
                    'x' => $xForMatches,
                    'name' => 'Matched Assets',
                    'value' => $matchesSummary[0]->NoOfMatches
                ];
            }
            return $chartData;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getAssetsMatchingUnmatchingSummary($request) {
        try {
            $query = DB::connection($this->conn)->table('AMDMatchesUnmatchesDetails')
                ->where('ClientId', $this->clientId)
                ->where('Type', $request->Type)
                ->when($request->Type == 'Unmatch', fn($q) =>
                    $q->where('SourceName', $request->SourceName)
                )
                ->select(
                    'MatchId',
                    'SourceName',
                    'ComparedWith',
                    'Type',
                    'HostName',
                    'MacAddress',
                    'IPAddress',
                    'BrandName',
                    'SerialNumber',
                    'SourceAssetDetailsJson',
                    'ComparedWithAssetDetailsJson'
                );

            if (isset($request->filterModel) && count($request->filterModel)) {
                $query = self::addTextFilter($request, $query);
            }

            if (isset($request->sortModel) && count($request->sortModel)) {
                // Loop through the sort model and apply sorting
                foreach ($request->sortModel as $sort) {
                    $query->orderBy($sort['colId'], $sort['sort']);
                }
            }
            // Get paginated data
            $result = $query->paginate($request->PerPage ?? ItemTech::PAGE_COUNT_10);

            // Decode JSON columns dynamically
            $result->getCollection()->transform(function ($item) {
                $sourceDetails = $this->processData(json_decode($item->SourceAssetDetailsJson)) ?? [];
                $comparedDetails = $this->processData(json_decode($item->ComparedWithAssetDetailsJson, true)) ?? [];
                unset($item->SourceAssetDetailsJson, $item->ComparedWithAssetDetailsJson);

                // Merge JSON keys directly into the row
                $item = (object)array_merge((array)$item, $sourceDetails, $comparedDetails);

                return $item;
            });

            return $result;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getAssetsMatchingUnmatchingDetails($request) {
        try {
            $data = DB::connection($this->conn)->table('AMDMatchesUnmatchesDetails')
                ->where('ClientId', $this->clientId)
                ->where('MatchId', $request->MatchId)
                ->select(
                    'SourceAssetDetailsJson',
                    'ComparedWithAssetDetailsJson'
                )
                ->first();
            if ($data) {
                return [
                    'SourceAssetDetails' => $this->processData(json_decode($data->SourceAssetDetailsJson)),
                    'ComparedWithAssetDetails' => $this->processData(json_decode($data->ComparedWithAssetDetailsJson))
                ];
            }
            return [];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function processData($jsonString)
    {
        // Check if the input is a valid JSON string
        if (is_string($jsonString)) {
            // Replace invalid JSON values like NaN with null
            $sanitizedJsonString = preg_replace('/\bNaN\b/', 'null', $jsonString);

            // Decode the sanitized JSON
            $decodedJson = json_decode($sanitizedJsonString, true);

            // Check for JSON decoding errors
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \Exception('JSON decoding error: ' . json_last_error_msg());
            }

            return $decodedJson;
        }

        // Return as-is if not a string
        return $jsonString;
    }

    /**
     * @SuppressWarnings("php:S134","php:S1067")
     */
    private static function addTextFilter($request, $query) { //NOSONAR
        try {
            // Process each filter
            foreach ($request->filterModel as $column => $filter) {
                if (
                    (
                        $filter['filterType'] === 'text'
                        && !isset($filter['type'])
                        && !array_key_exists('filter', $filter)
                    )
                    || (
                        $filter['filterType'] === 'date'
                        && !array_key_exists('dateFrom', $filter)
                    )
                ) {
                    $query->where(function ($q) use ($filter, $column) {
                        $first = true;
                        $index = 0;
                        $conditions = $filter["conditions"];
                        while (isset($conditions[$index])) {
                            $condition = $conditions[$index];
                            if ($first) {
                                self::applyTextFilter($q, $condition, $column);
                                $first = false;
                            } else {
                                $operator = isset($filter['operator']) ? $filter['operator'] : 'AND';
                                self::applyTextFilter($q, $condition, $column, $operator);
                            }
                            $index++;
                        }
                    });
                } elseif (
                    (
                        $filter['filterType'] === 'text'
                        && (
                            isset($filter['type'])
                            || array_key_exists('filter', $filter)
                        )
                    )
                    || (
                        $filter['filterType'] === 'date'
                        && array_key_exists('dateFrom', $filter)
                    )
                ) {
                    $query->where(function ($q) use ($filter, $column) {
                        self::applyTextFilter($q, $filter, $column);
                    });
                } else {
                    $query;
                }
            }
            return $query;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function applyTextFilter($query, $condition, $column, $operator = 'AND') {
        try {
                switch ($condition['type']) {
                    case 'contains':
                        $query->where($column, 'LIKE', '%' . $condition['filter'] . '%', $operator);
                        break;
                    case 'notContains':
                        $query->where($column, 'NOT LIKE', '%' . $condition['filter'] . '%', $operator);
                        break;
                    case 'equals':
                        if($condition['filterType'] === 'text') {
                            $query->where($column, '=', $condition['filter'], $operator);
                        } else {
                            $dateFrom = Carbon::parse($condition['dateFrom'])->startOfDay()->format(Y_M_D_H_I_S);
                            $query->whereDate($column, '=', $dateFrom, $operator);
                        }
                        break;
                    case 'notEquals':
                        $query->where($column, '!=', $condition['filter'], $operator);
                        break;
                    case 'startsWith':
                        $query->where($column, 'LIKE', $condition['filter'] . '%', $operator);
                        break;
                    case 'endsWith':
                        $query->where($column, 'LIKE', '%' . $condition['filter'], $operator);
                        break;
                    case 'blank':
                        $query->whereNull($column, $operator);
                        break;
                    case 'notBlank':
                        $query->whereNotNull($column, $operator);
                        break;
                    case 'inRange':
                        // Parse the dates from the condition
                        $dateFrom = Carbon::parse($condition['dateFrom'])->startOfDay()->format(Y_M_D_H_I_S);
                        $dateTo = isset($condition['dateTo'])
                        ? Carbon::parse($condition['dateTo'])->endOfDay()->format(Y_M_D_H_I_S)
                        : null;
                        $query->whereBetween($column, [$dateFrom, $dateTo], $operator);
                        break;
                    case 'lessThan':
                        $dateFrom = Carbon::parse($condition['dateFrom'])->format(Y_M_D_H_I_S);
                        $query->whereDate($column, '<', $dateFrom, $operator);
                        break;
                    case 'greaterThan':
                        $dateFrom = Carbon::parse($condition['dateFrom'])->format(Y_M_D_H_I_S);
                        $query->whereDate($column, '>', $dateFrom, $operator);
                        break;
                    default:
                        $query;
                }
                return $query;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
