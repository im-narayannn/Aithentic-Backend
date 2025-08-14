<?php

namespace App\Services\Traits\v8;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @SuppressWarnings("php:S112")
 */
trait CCMTrait {

    private function filterClientAndDate($q, $dates) {
        try {
            return $q->where('ClientId', $this->clientId)
            ->whereBetween('CostCubeDate', [$dates['startDate'], $dates['endDate']]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function calculateDate($req) {
        try {
            if($req->LastDays) {
                $startDate = Carbon::now($req->Timezone)->subDays($req->LastDays)->format('Y-m-d');
                $endDate = Carbon::now($req->Timezone)->format('Y-m-d');
            } else {
                $startDate = $req->StartDate;
                $endDate = $req->EndDate;
            }
            return [
                'startDate' => $startDate,
                'endDate' => $endDate
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
    private function getCostDistribution($groupByColumn, $tableName) {
        try {
            return DB::connection($this->conn)->table($tableName)
                ->selectRaw("{$groupByColumn} as GroupByColumn,
                                ROUND(SUM(AmortizeCost),2) AS AmortizeCost,
                                ROUND(SUM(CostInBillingCurrency),2) AS Cost,
                                ROUND(SUM(BudgetInBillingCurrency),2) As Budget");
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getCostBreakdown($groupByColumn, $tableName) {
        try {
            return DB::connection($this->conn)->table($tableName)
                ->selectRaw("{$groupByColumn} as GroupByColumn,
                    TagValue AS Project,
                    ROUND(Sum(CostInBillingCurrency),2) AS Cost");
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getOverallCostDistribution($period, $groupByColumn, $tableName) {
        try {
            return DB::connection($this->conn)->table($tableName)
                            ->when($period == "Daily", fn($q) => $q->selectRaw("{$groupByColumn} as GroupByColumn,
                                CostCubeDate as Period,
                                ROUND(Sum(CostInBillingCurrency),2) AS Cost"))
                            ->when($period == "Monthly", fn($q) => $q->selectRaw("{$groupByColumn} as GroupByColumn,
                                DATE_FORMAT(CostCubeDate, '%b %Y') AS Period,
                                ROUND(Sum(CostInBillingCurrency),2) AS Cost"))
                            ->when($period == "Quarterly", fn($q) => $q->selectRaw("{$groupByColumn} as GroupByColumn,
                                CONCAT(YEAR(CostCubeDate), '-Q', QUARTER(CostCubeDate)) AS Period,
                                ROUND(Sum(CostInBillingCurrency),2) AS Cost"))
                            ->when($period == "Yearly", fn($q) => $q->selectRaw("{$groupByColumn} as GroupByColumn,
                                YEAR(CostCubeDate) AS Period,
                                ROUND(Sum(CostInBillingCurrency),2) AS Cost"))
                            ->whereNotNull("{$groupByColumn}");
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function filterAccountResourceTagAndRegion($q, $req) {
        try {
            return $q->when($req->AccountName && count($req->AccountName), fn($q) => $q->whereIn('AccountName', $req->AccountName))
            ->when($req->Resource && count($req->Resource), fn($q) => $q->whereIn('Resource', $req->Resource))
            ->when($req->TagValue && count($req->TagValue), fn($q) => $q->whereIn('TagValue', $req->TagValue))
            ->when($req->Region && count($req->Region), fn($q) => $q->whereIn('Region', $req->Region));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
