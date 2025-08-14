<?php

namespace App\Services\Traits\v7;

use App\Models\Technology\ItemTech;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;

trait ManagementConsoleTrait {
    public function getStartDateAndEndDate($request, $currentDate) {
        try {
            $isCurrentQuarter = json_decode($request->isCurrent);
            $isWithinRange = false;
            if ($request->StartDate != null && $request->EndDate != null) {
                $isWithinRange = getHelperFunctions()->isDateWithinRange($currentDate, $request->StartDate, $request->EndDate);
            }
            if ($isCurrentQuarter || $isWithinRange) {
                $startDate = $currentDate->toDateString();
            } else {
                $startDate = Carbon::parse($request->StartDate)->toDateString();
            }

            if ($request->UpcomingDays == "QuarterEnd" || !$request->UpcomingDays) {
                $endDate = Carbon::parse($request->EndDate)->toDateString();
            } else {
                $endDate = Carbon::parse($startDate)->addDays($request->UpcomingDays)->toDateString();
            }

            $endDate1 = Carbon::parse($endDate)->addMonths(8)->toDateString();

            return [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'endDate_1' => $endDate1 ?? ''
            ];
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public function getSubscriptionAssets($clientId, $request) { //NOSONAR
        $currentDate = Carbon::now();
        $response = $this->getStartDateAndEndDate($request, $currentDate);
        $startDate = $response['startDate'];
        $endDate = $response['endDate'];

        $lifeCycleStatusStr = implode(',', fetchNonActiveLifeCycleStatusIds());
        $techTypeId = ItemTech::SUBSCRIPTION;
        $dbName = config('database.connections.mysql.database');

        return "
                WITH RECURSIVE DateIntervals AS (
                -- Anchor query for recurring payments
                SELECT
                    it.ClientId,
                    it.ItemTechId,
                    tc.FirstPaymentDate,
                    CASE
                        WHEN ct.CostTypeName = 'Fixed Length Contract'
                            AND tc.RenewalDate IS NOT NULL
                            AND (tc.RenewalDate BETWEEN '{$startDate}' AND '{$endDate}')
                            AND (tc.RenewalDate < IFNULL(tc.LastPaymentDate, '9999-12-31'))
                            THEN tc.RenewalDate
                        ELSE IFNULL(tc.LastPaymentDate, '9999-12-31')
                    END AS LastPaymentDate,
                    CASE
                        WHEN pp.PaymentPeriodName = 'Once' THEN tc.FirstPaymentDate
                        ELSE tc.FirstPaymentDate
                    END AS PaymentDate,
                    CASE
                        WHEN pp.PaymentPeriodName = 'Once' THEN NULL
                        WHEN pp.PaymentPeriodName = 'Monthly' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 1 MONTH)
                        WHEN pp.PaymentPeriodName = 'Quarterly' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 3 MONTH)
                        WHEN pp.PaymentPeriodName = 'Annual' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 1 YEAR)
                        WHEN pp.PaymentPeriodName = '2 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 2 YEAR)
                        WHEN pp.PaymentPeriodName = '3 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 3 YEAR)
                        WHEN pp.PaymentPeriodName = '4 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 4 YEAR)
                        WHEN pp.PaymentPeriodName = '5 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 5 YEAR)
                        WHEN pp.PaymentPeriodName = '10 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 10 YEAR)
                        ELSE NULL
                    END AS NextPaymentDate,
                    tc.RenewalDate,
                    ct.CostTypeName,
                    pp.PaymentPeriodName,
                    tc.BudgetPaymentValue
                FROM
                    $dbName.ItemTech AS it
                JOIN
                    $dbName.TechCostItemTechLink AS tcit ON tcit.ItemTechId = it.ItemTechId
                JOIN
                    $dbName.TechCost AS tc ON tc.TechCostId = tcit.TechCostId
                LEFT JOIN
                    $dbName.CostType AS ct ON ct.CostTypeId = tc.CostTypeId
                LEFT JOIN
                    $dbName.PaymentPeriod AS pp ON tc.PaymentPeriodId = pp.PaymentPeriodId
                WHERE
                    tc.FirstPaymentDate < IFNULL(tc.LastPaymentDate, '9999-12-31')
                    AND (tc.FirstPaymentDate < tc.LastPaymentDate OR tc.LastPaymentDate IS NULL)
                    AND it.ClientId = $clientId
                    AND ItemTechStatus = 'Active'
                    AND it.TechTypesId = $techTypeId
                    AND BudgetPaymentValue IS NOT NULL
                    AND BudgetPaymentValue <> 0
                    AND FirstPaymentDate IS NOT NULL
                    AND it.LifeCycleStatusId NOT IN ($lifeCycleStatusStr)

                UNION ALL

                -- Recursive query for recurring payments
                SELECT
                    v.ClientId,
                    v.ItemTechId,
                    v.FirstPaymentDate,
                    CASE
                        WHEN v.CostTypeName = 'Fixed Length Contract'
                            AND v.RenewalDate IS NOT NULL
                            AND (v.RenewalDate BETWEEN '{$startDate}' AND '{$endDate}')
                            AND v.RenewalDate < IFNULL(v.LastPaymentDate, '9999-12-31')
                            THEN v.RenewalDate
                        ELSE IFNULL(v.LastPaymentDate, '9999-12-31')
                    END AS LastPaymentDate,
                    v.NextPaymentDate AS PaymentDate,
                    CASE
                        WHEN v.PaymentPeriodName = 'Once' THEN NULL
                        WHEN v.PaymentPeriodName = 'Monthly' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 1 MONTH)
                        WHEN v.PaymentPeriodName = 'Quarterly' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 3 MONTH)
                        WHEN v.PaymentPeriodName = 'Annual' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 1 YEAR)
                        WHEN v.PaymentPeriodName = '2 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 2 YEAR)
                        WHEN v.PaymentPeriodName = '3 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 3 YEAR)
                        WHEN v.PaymentPeriodName = '4 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 4 YEAR)
                        WHEN v.PaymentPeriodName = '5 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 5 YEAR)
                        WHEN v.PaymentPeriodName = '10 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 10 YEAR)
                        ELSE NULL
                    END AS NextPaymentDate,
                    v.RenewalDate,
                    v.CostTypeName,
                    v.PaymentPeriodName,
                    v.BudgetPaymentValue
                FROM
                    DateIntervals AS v
                WHERE
                    v.NextPaymentDate <= '{$endDate}'
                    AND v.PaymentPeriodName != 'Once'
                    AND (v.FirstPaymentDate < v.LastPaymentDate OR v.LastPaymentDate IS NULL)
            )

            SELECT
                v.ClientId,
                v.ItemTechId,
                v.RenewalDate,
                v.PaymentPeriodName,
                SUM(v.BudgetPaymentValue) AS BudgetPaymentValue
            FROM
                DateIntervals AS v
            WHERE
                (v.PaymentPeriodName = 'Once' AND PaymentDate BETWEEN '{$startDate}' AND '{$endDate}')
                OR (v.PaymentPeriodName != 'Once' AND PaymentDate BETWEEN GREATEST(v.FirstPaymentDate, '{$startDate}') AND LEAST(v.LastPaymentDate, '{$endDate}'))
            GROUP BY
                v.ClientId,
                v.ItemTechId,
                v.PaymentPeriodName,
                v.RenewalDate
            ";
    }

    public function getQuarterBudget($clientId, $startDate, $endDate) {//NOSONAR
        $lifeCycleStatusStr = implode(',', fetchNonActiveLifeCycleStatusIds());
        $query = "
            WITH RECURSIVE DateIntervals AS (
                -- Anchor query for recurring payments
                SELECT
                    it.ItemTechId,
                    tc.FirstPaymentDate,
                    CASE
                        WHEN ct.CostTypeName = 'Fixed Length Contract'
                            AND tc.RenewalDate IS NOT NULL
                            AND (tc.RenewalDate BETWEEN '{$startDate}' AND '{$endDate}')
                            AND (tc.RenewalDate < IFNULL(tc.LastPaymentDate, '9999-12-31'))
                            THEN tc.RenewalDate
                        ELSE IFNULL(tc.LastPaymentDate, '9999-12-31')
                    END AS LastPaymentDate,
                    CASE
                        WHEN pp.PaymentPeriodName = 'Once' THEN tc.FirstPaymentDate
                        ELSE tc.FirstPaymentDate
                    END AS PaymentDate,
                    CASE
                        WHEN pp.PaymentPeriodName = 'Once' THEN NULL
                        WHEN pp.PaymentPeriodName = 'Monthly' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 1 MONTH)
                        WHEN pp.PaymentPeriodName = 'Quarterly' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 3 MONTH)
                        WHEN pp.PaymentPeriodName = 'Annual' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 1 YEAR)
                        WHEN pp.PaymentPeriodName = '2 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 2 YEAR)
                        WHEN pp.PaymentPeriodName = '3 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 3 YEAR)
                        WHEN pp.PaymentPeriodName = '4 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 4 YEAR)
                        WHEN pp.PaymentPeriodName = '5 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 5 YEAR)
                        WHEN pp.PaymentPeriodName = '10 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 10 YEAR)
                        ELSE NULL
                    END AS NextPaymentDate,
                    tc.RenewalDate,
                    ct.CostTypeName,
                    pp.PaymentPeriodName,
                    tc.BudgetPaymentValue
                FROM
                    ItemTech AS it
                JOIN
                    TechCostItemTechLink AS tcit ON tcit.ItemTechId = it.ItemTechId
                JOIN
                    TechCost AS tc ON tc.TechCostId = tcit.TechCostId
                LEFT JOIN
                    CostType AS ct ON ct.CostTypeId = tc.CostTypeId
                LEFT JOIN
                    PaymentPeriod AS pp ON tc.PaymentPeriodId = pp.PaymentPeriodId
                WHERE
                    tc.FirstPaymentDate < IFNULL(tc.LastPaymentDate, '9999-12-31')
                    AND (tc.FirstPaymentDate < tc.LastPaymentDate OR tc.LastPaymentDate IS NULL)
                    AND it.ClientId = $clientId
                    AND ItemTechStatus = 'Active'
                    AND BudgetPaymentValue IS NOT NULL
                    AND BudgetPaymentValue <> 0
                    AND FirstPaymentDate IS NOT NULL
                    AND it.LifeCycleStatusId NOT IN ($lifeCycleStatusStr)

                UNION ALL

                -- Recursive query for recurring payments
                SELECT
                    v.ItemTechId,
                    v.FirstPaymentDate,
                    CASE
                        WHEN v.CostTypeName = 'Fixed Length Contract'
                            AND v.RenewalDate IS NOT NULL
                            AND (v.RenewalDate BETWEEN '{$startDate}' AND '{$endDate}')
                            AND v.RenewalDate < IFNULL(v.LastPaymentDate, '9999-12-31')
                            THEN v.RenewalDate
                        ELSE IFNULL(v.LastPaymentDate, '9999-12-31')
                    END AS LastPaymentDate,
                    v.NextPaymentDate AS PaymentDate,
                    CASE
                        WHEN v.PaymentPeriodName = 'Once' THEN NULL
                        WHEN v.PaymentPeriodName = 'Monthly' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 1 MONTH)
                        WHEN v.PaymentPeriodName = 'Quarterly' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 3 MONTH)
                        WHEN v.PaymentPeriodName = 'Annual' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 1 YEAR)
                        WHEN v.PaymentPeriodName = '2 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 2 YEAR)
                        WHEN v.PaymentPeriodName = '3 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 3 YEAR)
                        WHEN v.PaymentPeriodName = '4 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 4 YEAR)
                        WHEN v.PaymentPeriodName = '5 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 5 YEAR)
                        WHEN v.PaymentPeriodName = '10 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 10 YEAR)
                        ELSE NULL
                    END AS NextPaymentDate,
                    v.RenewalDate,
                    v.CostTypeName,
                    v.PaymentPeriodName,
                    v.BudgetPaymentValue
                FROM
                    DateIntervals AS v
                WHERE
                    v.NextPaymentDate <= '{$endDate}'
                    AND v.PaymentPeriodName != 'Once'
                    AND (v.FirstPaymentDate < v.LastPaymentDate OR v.LastPaymentDate IS NULL)
            )

            SELECT
                v.ItemTechId,
                SUM(v.BudgetPaymentValue) AS TotalBudget
            FROM
                DateIntervals AS v
            WHERE
                (v.PaymentPeriodName = 'Once' AND PaymentDate BETWEEN '{$startDate}' AND '{$endDate}')
                OR (v.PaymentPeriodName != 'Once' AND PaymentDate BETWEEN GREATEST(v.FirstPaymentDate, '{$startDate}') AND LEAST(v.LastPaymentDate, '{$endDate}'))
            GROUP BY
                v.ItemTechId
        ";

        // Execute the raw query
        $results = DB::table(DB::raw('(' . $query . ')as tc'))
                    ->selectRaw('
                                SUM(
                                    TotalBudget
                                ) as TotalBudget
                            ')->first();

        // Return the first TotalBudget or 0 if none found
        return $results->TotalBudget ?? 0;
    }

    public function getMonthsSql($clientId, $startDate, $endDate) {
        $startDate = Carbon::parse($startDate);
        $endDate = Carbon::parse($endDate);

        // Initialize an empty array to hold SQL parts
        $monthSqlParts = [];

        $currentDate = $startDate->copy();

        while ($currentDate->startOfMonth() <= $endDate) {
            // Get the start and end of the current month
            $startOfMonth = $currentDate->copy()->startOfMonth();
            $endOfMonth = $currentDate->copy()->endOfMonth();

            // Adjust the start and end of the month based on the overall date range
            $actualStart = ($currentDate->isSameMonth($startDate)) ? $startDate : $startOfMonth;
            $actualEnd = ($currentDate->isSameMonth($endDate)) ? $endDate : $endOfMonth;

            // Format month as three-letter abbreviation
            $monthAbbreviation = $currentDate->format('M');

            // Create SQL part for this month
            $monthSqlParts[] = "SELECT '$clientId' as ClientId, '$monthAbbreviation' AS MonthName, '{$actualStart->toDateString()}' AS start_of_month, '{$actualEnd->toDateString()}' AS end_of_month";

            // Move to the next month
            $currentDate->addMonth();
        }
        // Combine all SQL parts with UNION ALL
        return implode(' UNION ALL ', $monthSqlParts);
    }

    public function getMonthsBudget($clientId, $monthSql) {//NOSONAR
        $lifeCycleStatusStr = implode(',', fetchNonActiveLifeCycleStatusIds());
        return "
            WITH RECURSIVE DateIntervals AS (
                -- Anchor query for recurring payments
                SELECT
                    it.ItemTechId,
                    tt.TechType,
                    tt.TechTypesId,
                    start_of_month,
                    end_of_month,
                    MonthName,
                    tc.FirstPaymentDate,
                    CASE
                        WHEN ct.CostTypeName = 'Fixed Length Contract'
                            AND tc.RenewalDate IS NOT NULL
                            AND (tc.RenewalDate BETWEEN start_of_month AND end_of_month)
                            AND (tc.RenewalDate < IFNULL(tc.LastPaymentDate, '9999-12-31'))
                            THEN tc.RenewalDate
                        ELSE IFNULL(tc.LastPaymentDate, '9999-12-31')
                    END AS LastPaymentDate,
                    CASE
                        WHEN pp.PaymentPeriodName = 'Once' THEN tc.FirstPaymentDate
                        ELSE tc.FirstPaymentDate
                    END AS PaymentDate,
                    CASE
                        WHEN pp.PaymentPeriodName = 'Once' THEN NULL
                        WHEN pp.PaymentPeriodName = 'Monthly' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 1 MONTH)
                        WHEN pp.PaymentPeriodName = 'Quarterly' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 3 MONTH)
                        WHEN pp.PaymentPeriodName = 'Annual' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 1 YEAR)
                        WHEN pp.PaymentPeriodName = '2 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 2 YEAR)
                        WHEN pp.PaymentPeriodName = '3 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 3 YEAR)
                        WHEN pp.PaymentPeriodName = '4 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 4 YEAR)
                        WHEN pp.PaymentPeriodName = '5 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 5 YEAR)
                        WHEN pp.PaymentPeriodName = '10 Years' THEN DATE_ADD(tc.FirstPaymentDate, INTERVAL 10 YEAR)
                        ELSE NULL
                    END AS NextPaymentDate,
                    tc.RenewalDate,
                    ct.CostTypeName,
                    pp.PaymentPeriodName,
                    tc.BudgetPaymentValue
                FROM
                    ItemTech AS it
                JOIN
                    TechTypes as tt ON tt.TechTypesId  = it.TechTypesId
                JOIN
                    TechCostItemTechLink AS tcit ON tcit.ItemTechId = it.ItemTechId
                JOIN
                    TechCost AS tc ON tc.TechCostId = tcit.TechCostId
                LEFT JOIN
                    CostType AS ct ON ct.CostTypeId = tc.CostTypeId
                LEFT JOIN
                    PaymentPeriod AS pp ON tc.PaymentPeriodId = pp.PaymentPeriodId
                JOIN ($monthSql) as m ON m.ClientId = it.ClientId
                WHERE
                    tc.FirstPaymentDate < IFNULL(tc.LastPaymentDate, '9999-12-31')
                    AND (tc.FirstPaymentDate < tc.LastPaymentDate OR tc.LastPaymentDate IS NULL)
                    AND it.ClientId = $clientId
                    AND ItemTechStatus = 'Active'
                    AND BudgetPaymentValue IS NOT NULL
                    AND BudgetPaymentValue <> 0
                    AND FirstPaymentDate IS NOT NULL
                    AND it.LifeCycleStatusId NOT IN ($lifeCycleStatusStr)

                UNION ALL

                -- Recursive query for recurring payments
                SELECT
                    v.ItemTechId,
                    v.TechType,
                    v.TechTypesId,
                    start_of_month,
                    end_of_month,
                    MonthName,
                    v.FirstPaymentDate,
                    CASE
                        WHEN v.CostTypeName = 'Fixed Length Contract'
                            AND v.RenewalDate IS NOT NULL
                            AND (v.RenewalDate BETWEEN start_of_month AND end_of_month)
                            AND v.RenewalDate < IFNULL(v.LastPaymentDate, '9999-12-31')
                            THEN v.RenewalDate
                        ELSE IFNULL(v.LastPaymentDate, '9999-12-31')
                    END AS LastPaymentDate,
                    v.NextPaymentDate AS PaymentDate,
                    CASE
                        WHEN v.PaymentPeriodName = 'Once' THEN NULL
                        WHEN v.PaymentPeriodName = 'Monthly' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 1 MONTH)
                        WHEN v.PaymentPeriodName = 'Quarterly' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 3 MONTH)
                        WHEN v.PaymentPeriodName = 'Annual' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 1 YEAR)
                        WHEN v.PaymentPeriodName = '2 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 2 YEAR)
                        WHEN v.PaymentPeriodName = '3 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 3 YEAR)
                        WHEN v.PaymentPeriodName = '4 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 4 YEAR)
                        WHEN v.PaymentPeriodName = '5 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 5 YEAR)
                        WHEN v.PaymentPeriodName = '10 Years' THEN DATE_ADD(v.NextPaymentDate, INTERVAL 10 YEAR)
                        ELSE NULL
                    END AS NextPaymentDate,
                    v.RenewalDate,
                    v.CostTypeName,
                    v.PaymentPeriodName,
                    v.BudgetPaymentValue
                FROM
                    DateIntervals AS v
                WHERE
                    v.NextPaymentDate <= end_of_month
                    AND v.PaymentPeriodName != 'Once'
                    AND (v.FirstPaymentDate < v.LastPaymentDate OR v.LastPaymentDate IS NULL)
            )

            SELECT
                v.ItemTechId,
                TechType,
                TechTypesId,
                start_of_month,
                end_of_month,
                MonthName,
                BudgetPaymentValue
            FROM
                DateIntervals AS v
            WHERE
                (v.PaymentPeriodName = 'Once' AND PaymentDate BETWEEN start_of_month AND end_of_month)
                OR (v.PaymentPeriodName != 'Once' AND PaymentDate BETWEEN GREATEST(v.FirstPaymentDate, start_of_month) AND LEAST(v.LastPaymentDate, end_of_month))
            GROUP BY
                v.ItemTechId,
                TechType,
                TechTypesId,
                start_of_month,
                end_of_month,
                MonthName,
                BudgetPaymentValue
        ";
    }
}
