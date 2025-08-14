<?php

namespace App\Services\v8\ComponentCache\Components;

use App\Exceptions\CustomException;
use App\Services\v8\ComponentCache\ComponentCacheable;
use Illuminate\Support\Facades\DB;

class CriticalAgedAssets implements ComponentCacheable
{
    public function generate(int $clientId): array
    {
        try {
            $response = [];
            $companyId = DB::table('CompanyClientLink')
                ->where('ClientId', $clientId)
                ->value('CompanyId');
            $allAssetsWithBudget = DB::table('v_critically_aged_with_budget_value')->where('ClientId', $clientId)->orderByRaw("TechType ASC, GroupName ASC, BrandName ASC")->get()->toArray();
            $allAssetsWithoutBudget = DB::table('v_critically_aged_without_budget_value')->where('ClientId', $clientId)->orderByRaw("TechType ASC, GroupName ASC, BrandName ASC")->get()->toArray();
            $industry = industry($companyId);
            $revenue = $industry ? $industry->Revenue : 0;
            $mainData = [];
            foreach ($allAssetsWithBudget as $asset) {
                array_push($mainData, [$asset->TechType, $asset->GroupName, $asset->BrandName, __('message.totals'), $asset->over_5_yrs_asset_count, $asset->over_5_yrs_budget_value, $asset->over_3_5_yrs_asset_count, $asset->over_3_5_yrs_budget_value, $asset->less_than_3_years_asset_count, $asset->less_than_3_years_budget_value, $asset->unknown_age_asset_count, $asset->unknown_age_budget_value]);
                foreach ($allAssetsWithoutBudget as $key => $noBudgetAsset) {
                    if ($noBudgetAsset->TechType == $asset->TechType && $noBudgetAsset->GroupName == $asset->GroupName && $noBudgetAsset->BrandName == $asset->BrandName && $noBudgetAsset->BrandName) {
                        array_push($mainData, [$noBudgetAsset->TechType, $noBudgetAsset->GroupName, $noBudgetAsset->BrandName, __('message.totals_without_cost'), $noBudgetAsset->over_5_yrs_asset_count, '', $noBudgetAsset->over_3_5_yrs_asset_count, '', $noBudgetAsset->less_than_3_years_asset_count, '', $noBudgetAsset->unknown_age_asset_count, '']);
                        unset($allAssetsWithoutBudget[$key]);
                    }
                }
            }
            foreach ($allAssetsWithoutBudget as $key => $asset) {
                array_push($mainData, [$asset->TechType, $asset->GroupName, $asset->BrandName, __('message.totals_without_cost'), $asset->over_5_yrs_asset_count, '', $asset->over_3_5_yrs_asset_count, '', $asset->less_than_3_years_asset_count, '', $asset->unknown_age_asset_count, '']);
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
        return "cache:client:{$clientId}:dashboard:it_performence:critical_aged_assets";
    }

    public function ttl(): int
    {
        return 86400; // 24 hours in seconds
    }
}
