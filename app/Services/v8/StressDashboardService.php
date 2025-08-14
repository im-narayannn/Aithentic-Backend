<?php

namespace App\Services\v8;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * @SuppressWarnings("php:S112")
 */
class StressDashboardService
{

    /**
     * @var string
     */
    protected $conn = 'mysql_dwh';

    /**
     * The database connection name for the SIP database.
     *
     * @var string
     */
    protected $sipConnection = 'mysql_sip';

    private $req;
    private $user;
    public $columns;
    protected $limit;
    protected $offset;

    /**
     * @var integer
     */
    protected $clientId;

    public function setRequest($req, $user)
    {
        $this->req = $req;
        $this->user = $user;
        return $this;
    }

    public function exportDailyDetailed($limit = 5000, $offset = 0)
    {
        try {

            $this->clientId =  $this->user->userClientLink->ClientId;

            $this->limit = $limit;
            $this->offset = $offset;

            $this->columns = collect($this->req->columnState ?? [])
                ->pluck('colId')->filter()->unique()->values()->all();

            $scannedOn = Carbon::parse($this->req->ScannedOn);
            $start = $scannedOn->copy()->startOfDay()->toDateTimeString();
            $end = $scannedOn->copy()->endOfDay()->toDateTimeString();

            $query = DB::connection($this->conn)->table('StressHostsDetails')
                ->select($this->columns)
                ->where('ClientId', $this->clientId)
                ->whereBetween('ScannedOn', [$start, $end])
                ->limit($limit)
                ->offset($offset);;

            // Apply dynamic filters
            $this->applyFilters($query);

            // Apply sorting
            $sortModel = $this->req->sortModel ?? [];
            foreach ($sortModel as $sort) {
                if ($sort['colId'] === 'StressLevel') {
                    $query->orderByRaw("
                    CASE StressLevel
                        WHEN 'high' THEN 0
                        WHEN 'moderate' THEN 1
                        WHEN 'low' THEN 2
                        ELSE 999
                    END " . strtoupper($sort['sort']));
                } elseif ($sort['colId'] === 'HighStressCategory') {
                    $query->orderByRaw("
                        CASE HighStressCategory
                            WHEN 'Stressed Occasionally' THEN " . ($sort['sort'] === 'asc' ? 0 : 2) . "
                            WHEN 'Stressed Regularly' THEN 1
                            WHEN 'Stressed Daily' THEN " . ($sort['sort'] === 'asc' ? 2 : 0) . "
                            ELSE 999
                        END ASC
                    ");
                } else {
                    $query->orderBy($sort['colId'], $sort['sort']);
                }
            }

            return $query->get()->map(fn($row) => (array) $row)->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function applyFilters($query)
    {
        $filterModel = $this->req->filterModel ?? [];
        $orFilterColumns = $this->req->orFilterColumns ?? [];

        if (!empty($orFilterColumns) && !empty($filterModel)) {
            $this->applyOrFilters($query, $filterModel, $orFilterColumns);
        }

        $this->applyAndFilters($query, $filterModel, $orFilterColumns);
    }

    private function applyOrFilters($query, array $filterModel, array $orFilterColumns)
    {
        $query->where(function ($mainGroup) use ($orFilterColumns, $filterModel) {
            foreach ($orFilterColumns as $column) {
                if (!isset($filterModel[$column])) continue;

                $conditions = $filterModel[$column]['conditions'] ?? [$filterModel[$column]];

                $mainGroup->orWhere(function ($group) use ($column, $conditions) {
                    $this->applyConditionGroup($group, $column, $conditions);
                });
            }
        });
    }

    private function applyAndFilters($query, array $filterModel, array $orFilterColumns)
    {
        foreach ($filterModel as $column => $filter) {
            if (in_array($column, $orFilterColumns)) continue;

            $conditions = $filter['conditions'] ?? [$filter];
            $operatorType = strtoupper($filter['operator'] ?? 'AND');

            $query->where(function ($sub) use ($column, $conditions, $operatorType) {
                foreach ($conditions as $cond) {
                    if (!isset($cond['type'])) continue;

                    $clause = fn($q) => $this->applyCondition($q, $column, $cond);

                    $operatorType === 'OR' ? $sub->orWhere($clause) : $sub->where($clause);
                }
            });
        }
    }

    private function applyConditionGroup($group, string $column, array $conditions)
    {
        foreach ($conditions as $cond) {
            if (!isset($cond['type'])) continue;

            $this->applyCondition($group, $column, $cond);
        }
    }

    private function applyCondition($query, $column, $cond)
    {
        switch ($cond['type']) {
            case 'contains':
                $query->where($column, 'LIKE', '%' . $cond['filter'] . '%');
                break;
            case 'doesNotContain':
                $query->where($column, 'NOT LIKE', '%' . $cond['filter'] . '%');
                break;
            case 'equals':
                $query->where($column, '=', $cond['filter']);
                break;
            case 'notEqual':
                $query->where($column, '!=', $cond['filter']);
                break;
            case 'startsWith':
                $query->where($column, 'LIKE', $cond['filter'] . '%');
                break;
            case 'endsWith':
                $query->where($column, 'LIKE', '%' . $cond['filter']);
                break;
            case 'blank':
                $query->where(function ($q) use ($column) {
                    $q->whereNull($column)->orWhere($column, '');
                });
                break;
            case 'notBlank':
                $query->where(function ($q) use ($column) {
                    $q->whereNotNull($column)->where($column, '!=', '');
                });
                break;
            case 'greaterThan':
                $query->where($column, '>', $cond['filter']);
                break;
            case 'greaterThanOrEqual':
                $query->where($column, '>=', $cond['filter']);
                break;
            case 'lessThan':
                $query->where($column, '<', $cond['filter']);
                break;
            case 'lessThanOrEqual':
                $query->where($column, '<=', $cond['filter']);
                break;
        }
    }
}
