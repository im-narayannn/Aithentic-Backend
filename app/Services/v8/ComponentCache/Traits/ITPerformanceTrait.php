<?php

namespace App\Services\v8\ComponentCache\Traits;

use Illuminate\Support\Facades\DB;

trait ITPerformanceTrait
{
    /**
     * Return data‑quality metrics for a client.
     * Feel free to keep the original query untouched.
     */
    protected function dataQualityBaseQuery(int $clientId)
    {
        $subquery = DB::table('ItemTech')
            ->join('CompanyClientLink as ccl', 'ccl.ClientId', '=', 'ItemTech.ClientId')
            ->join('CompanyIndustry as ci', 'ccl.CompanyId', '=', 'ci.CompanyId')
            ->leftJoin('TechCostItemTechLink as tcl', 'tcl.ItemTechId', '=', 'ItemTech.ItemTechId')
            ->leftJoin('TechCost as tc', 'tc.TechCostId', '=', 'tcl.TechCostId')
            ->leftJoin('PaymentPeriod as pp', 'pp.PaymentPeriodId', '=', 'tc.PaymentPeriodId')
            ->leftJoin('CostType as ct', 'ct.CostTypeId', '=', 'tc.CostTypeId')
            ->leftJoin('TechTypes as tts', 'tts.TechTypesId', '=', 'ItemTech.TechTypesId')
            ->leftJoin('TechGroup as tg', 'tg.TechGroupId', '=', 'ItemTech.TechGroupId')
            ->crossJoin(DB::raw('(SELECT CURDATE() AS TODAY) t3'))
            ->where('ItemTech.ClientId', $clientId)
            ->whereNotIn('ItemTech.LifeCycleStatusId', fetchNonActiveLifeCycleStatusIds())
            ->select([
                'ccl.ClientId',
                DB::raw("((CASE
                    WHEN (
                        (ci.Q1Start > tc.FirstPaymentDate AND
                            ci.Q1Start > tc.LastPaymentDate
                            AND t3.TODAY > tc.LastPaymentDate AND
                            tc.FirstPaymentDate < tc.LastPaymentDate) OR
                        (tc.FirstPaymentDate > LAST_DAY(ci.Q1Start + INTERVAL 364 DAY) AND
                            tc.LastPaymentDate > LAST_DAY(ci.Q1Start + INTERVAL 364 DAY))
                    ) THEN NULL
                    WHEN (
                        ci.Q1Start > tc.FirstPaymentDate AND
                        ci.Q1Start < tc.LastPaymentDate AND
                        t3.TODAY > tc.LastPaymentDate AND
                        ItemTech.ItemTechStatus <> 'Active'
                    ) THEN 1
                    WHEN (
                        ci.Q1Start > tc.FirstPaymentDate AND
                        ci.Q1Start < tc.LastPaymentDate AND
                        t3.TODAY < tc.LastPaymentDate AND
                        ItemTech.ItemTechStatus <> 'Active'
                    ) THEN 1
                    WHEN (
                        ci.Q1Start < tc.FirstPaymentDate AND
                        ci.Q1Start < tc.LastPaymentDate AND
                        t3.TODAY > tc.LastPaymentDate AND
                        ItemTech.ItemTechStatus <> 'Active'
                    ) THEN 1
                    WHEN (
                        ci.Q1Start < tc.FirstPaymentDate AND
                        ci.Q1Start < tc.LastPaymentDate AND
                        t3.TODAY < tc.LastPaymentDate AND
                        t3.TODAY < tc.FirstPaymentDate AND
                        (LAST_DAY(ci.Q1Start + INTERVAL 364 DAY) < tc.LastPaymentDate OR
                        LAST_DAY(ci.Q1Start + INTERVAL 364 DAY) > tc.LastPaymentDate) AND
                        ItemTech.ItemTechStatus <> 'Active'
                    ) THEN 1
                    WHEN (
                        ci.Q1Start < tc.FirstPaymentDate AND
                        ci.Q1Start < tc.LastPaymentDate AND
                        t3.TODAY < tc.LastPaymentDate AND
                        ItemTech.ItemTechStatus <> 'Active'
                    ) THEN 1
                END) * tc.BudgetPaymentValue) AS fy_in_not_active"),
                DB::raw("(CASE
                    WHEN ItemTech.ItemTechStatus = 'Active' AND
                    tc.BudgetPaymentValue IS NOT NULL THEN tc.BudgetPaymentValue
                END) AS item_active_with_budget"),
                DB::raw("(
                CASE
                    WHEN ItemTech.ItemTechStatus = 'Active' AND
                        tc.BudgetPaymentValue IS NULL AND
                        tts.TechType <> 'Freeware' THEN 1
                END) AS item_active_without_budget"),
                DB::raw("(
                CASE
                    WHEN ItemTech.ItemTechStatus = 'Active' AND
                    tc.RenewalDate IS NULL THEN 1
                END) AS item_active_without_renewal_date"),
                DB::raw("(
                CASE
                    WHEN ItemTech.ItemTechStatus = 'Active' AND
                    tc.RenewalDate IS NULL THEN tc.BudgetPaymentValue
                END) AS total_budget_without_renewal_date"),
                DB::raw("(
                CASE
                    WHEN ((ci.Q1Start > tc.FirstPaymentDate AND
                    ci.Q1Start > tc.LastPaymentDate AND
                    t3.TODAY > tc.LastPaymentDate AND
                    tc.FirstPaymentDate < tc.LastPaymentDate) OR
                    (tc.FirstPaymentDate > LAST_DAY(ci.Q1Start + INTERVAL 364 DAY) AND
                    tc.LastPaymentDate > LAST_DAY(ci.Q1Start + INTERVAL 364 DAY))) AND
                    ItemTech.ItemTechStatus = 'Active' THEN tc.BudgetPaymentValue
                END) AS fy_out_active")
            ])->toSql();

        return DB::table(DB::raw("($subquery) as v_tmp"))
            ->groupBy('ClientId')
            ->select([
                'ClientId',
                DB::raw('COUNT(fy_out_active) AS ActiveAssetsOutFYCount'),
                DB::raw('SUM(fy_out_active) AS ActiveAssetsOutFYSum'),
                DB::raw('COUNT(fy_in_not_active) AS InactiveAssetsInFYCount'),
                DB::raw('SUM(fy_in_not_active) AS InactiveAssetsInFYSum'),
                DB::raw('COUNT(item_active_with_budget) AS ActiveAssetsWithBudgetQTY'),
                DB::raw('SUM(item_active_with_budget) AS ActiveAssetsWithBudgetSum'),
                DB::raw('COUNT(item_active_without_budget) AS ActiveAssetsWithoutBudgetQTY'),
                DB::raw('NULL AS ActiveAssetsWithoutBudgetSum'),
                DB::raw('COUNT(item_active_without_renewal_date) AS ActiveAssetsWithRenewalQTY'),
                DB::raw('SUM(total_budget_without_renewal_date) AS ActiveAssetsWitoutRenewalBudgetSum')
            ])->setBindings(array_merge([$clientId], fetchNonActiveLifeCycleStatusIds()))->first();
    }
}
