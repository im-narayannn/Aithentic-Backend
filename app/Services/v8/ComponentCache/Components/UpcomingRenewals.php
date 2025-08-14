<?php

namespace App\Services\v8\ComponentCache\Components;

use App\Exceptions\CustomException;
use App\Services\v8\ComponentCache\ComponentCacheable;
use Illuminate\Support\Facades\DB;

class UpcomingRenewals implements ComponentCacheable
{
    public function generate(int $clientId): array
    {
        try {
            $companyId = DB::table('CompanyClientLink')
                ->where('ClientId', $clientId)
                ->value('CompanyId');
            $response = [];
            $allAssetsWithBudget = DB::table('v_upcoming_renewals_with_budget_value')
                ->where('ClientId', $clientId)
                //RenewalDatePresnt 0 means asset
                //has Freeware/Certificate Techtype and
                //Renewaldate is null, client doesn't want to include these
                ->where('RenewalDatePresent', 1)
                ->orderByRaw("TechType ASC, GroupName ASC, BrandName ASC")
                ->get()->toArray();
            $allAssetsWithoutBudget = DB::table('v_upcoming_renewals_without_budget_value')
                ->where('ClientId', $clientId)
                //RenewalDatePresnt 0 means asset
                //has Freeware/Certificate Techtype and
                //Renewaldate is null, client doesn't want to include these
                ->where('RenewalDatePresent', 1)
                ->orderByRaw("TechType ASC, GroupName ASC, BrandName ASC")
                ->get()->toArray();
            $industry = industry($companyId);
            $revenue = $industry ? $industry->Revenue : 0;
            $mainData = [];
            foreach ($allAssetsWithBudget as $asset) {
                array_push($mainData, [
                    $asset->TechType,
                    $asset->GroupName,
                    $asset->BrandName,
                    __('message.totals'),
                    $asset->in_30_days_asset_count,
                    $asset->in_30_days_budget_value,
                    $asset->in_60_days_asset_count,
                    $asset->in_60_days_budget_value,
                    $asset->in_90_days_asset_count,
                    $asset->in_90_days_budget_value,
                    $asset->in_120_days_asset_count,
                    $asset->in_120_days_budget_value,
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
                            $noBudgetAsset->in_30_days_asset_count,
                            '',
                            $noBudgetAsset->in_60_days_asset_count,
                            '',
                            $noBudgetAsset->in_90_days_asset_count,
                            '',
                            $noBudgetAsset->in_120_days_asset_count,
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
                    $asset->in_30_days_asset_count,
                    '',
                    $asset->in_60_days_asset_count,
                    '',
                    $asset->in_90_days_asset_count,
                    '',
                    $asset->in_120_days_asset_count,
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
        return "cache:client:{$clientId}:dashboard:it_performence:upcoming_renewals";
    }

    public function ttl(): int
    {
        return 86400; // 24 hours in seconds
    }
}
