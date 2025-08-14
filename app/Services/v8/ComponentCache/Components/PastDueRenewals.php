<?php

namespace App\Services\v8\ComponentCache\Components;

use App\Exceptions\CustomException;
use App\Services\v8\ComponentCache\ComponentCacheable;
use Illuminate\Support\Facades\DB;

class PastDueRenewals implements ComponentCacheable
{
    public function generate(int $clientId): array
    {
        try {
            $companyId = DB::table('CompanyClientLink')
                ->where('ClientId', $clientId)
                ->value('CompanyId');
            $response = [];
            $allAssetsWithBudget = DB::table('v_past_due_renewals_with_budget_value')->where('ClientId', $clientId)->orderByRaw("TechType ASC, GroupName ASC, BrandName ASC")->get()->toArray();
            $allAssetsWithoutBudget = DB::table('v_past_due_renewals_without_budget_value')->where('ClientId', $clientId)->orderByRaw("TechType ASC, GroupName ASC, BrandName ASC")->get()->toArray();
            $industry = industry($companyId);
            $revenue = $industry ? $industry->Revenue : 0;
            $mainData = [];
            foreach ($allAssetsWithBudget as $asset) {
                array_push($mainData, [
                    $asset->TechType,
                    $asset->GroupName,
                    $asset->BrandName,
                    __('message.totals'),
                    $asset->over_12_month_asset_count,
                    $asset->over_12_month_budget_value,
                    $asset->over_9_12_month_asset_count,
                    $asset->over_9_12_month_budget_value,
                    $asset->over_6_9_month_asset_count,
                    $asset->over_6_9_month_budget_value,
                    $asset->over_3_6_month_asset_count,
                    $asset->over_3_6_month_budget_value,
                    $asset->over_1_3_month_asset_count,
                    $asset->over_1_3_month_budget_value,
                    $asset->less_than_1_month_asset_count,
                    $asset->less_than_1_month_budget_value,
                    $asset->unknown_date_asset_count,
                    $asset->unknown_date_budget_value
                ]);
                foreach ($allAssetsWithoutBudget as $key => $noBudgetAsset) {
                    if ($noBudgetAsset->TechType == $asset->TechType && $noBudgetAsset->GroupName == $asset->GroupName && $noBudgetAsset->BrandName == $asset->BrandName && $noBudgetAsset->BrandName) {
                        array_push($mainData, [
                            $noBudgetAsset->TechType,
                            $noBudgetAsset->GroupName,
                            $noBudgetAsset->BrandName,
                            __('message.totals_without_cost'),
                            $noBudgetAsset->over_12_month_asset_count,
                            '',
                            $noBudgetAsset->over_9_12_month_asset_count,
                            '',
                            $noBudgetAsset->over_6_9_month_asset_count,
                            '',
                            $noBudgetAsset->over_3_6_month_asset_count,
                            '',
                            $noBudgetAsset->over_1_3_month_asset_count,
                            '',
                            $noBudgetAsset->less_than_1_month_asset_count,
                            '',
                            $noBudgetAsset->unknown_date_asset_count
                        ]);
                        unset($allAssetsWithoutBudget[$key]);
                    }
                }
            }
            foreach ($allAssetsWithoutBudget as $key => $asset) {
                array_push($mainData, [
                    $asset->TechType,
                    $asset->GroupName,
                    $asset->BrandName,
                    __('message.totals_without_cost'),
                    $asset->over_12_month_asset_count,
                    '',
                    $asset->over_9_12_month_asset_count,
                    '',
                    $asset->over_6_9_month_asset_count,
                    '',
                    $asset->over_3_6_month_asset_count,
                    '',
                    $asset->over_1_3_month_asset_count,
                    '',
                    $asset->less_than_1_month_asset_count,
                    '',
                    $asset->unknown_date_asset_count
                ]);
            }
            $response['Data'] = $mainData;
            $response['Revenue'] = $revenue;

            return $response;
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function key(int $clientId): string
    {
        return "cache:client:{$clientId}:dashboard:it_performence:past_due_renewals";
    }

    public function ttl(): int
    {
        return 86400; // 24 hours in seconds
    }
}
