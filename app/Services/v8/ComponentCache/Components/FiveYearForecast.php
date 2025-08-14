<?php

namespace App\Services\v8\ComponentCache\Components;

use App\Exceptions\CustomException;
use App\Services\v8\ComponentCache\ComponentCacheable;
use App\Services\v8\ComponentCache\Traits\ITPerformanceTrait;
use Illuminate\Support\Facades\DB;

class FiveYearForecast implements ComponentCacheable
{
    use ITPerformanceTrait;

    public function generate(int $clientId): array
    {
        try {
            $response = [];
            $companyId = DB::table('CompanyClientLink')
                ->where('ClientId', $clientId)
                ->value('CompanyId');
            $dataQuality = $dataQuality = $this->dataQualityBaseQuery($clientId);
            $industry = industry($companyId);
            $revenue = $industry ? $industry->Revenue : 0;

            $forecastData = DB::table('v_it_forecast_spend_4_years')
                ->selectRaw(
                    'SUM(current_quarter_payment) as current_quarter_payment,
                                SUM(next_quarter_payment) as next_quarter_payment,
                                SUM(current_fy) as current_fy,
                                SUM(fy_plus_1) as fy_plus_1,
                                SUM(fy_plus_2) as fy_plus_2,
                                SUM(fy_plus_3) as fy_plus_3,
                                SUM(fy_plus_4) as fy_plus_4,
                                TechType, GroupName, BrandName, SupplierName, ExpenseType'
                )
                ->orderByRaw("TechType ASC, GroupName ASC, BrandName ASC, SupplierName ASC, ExpenseType ASC")
                ->groupByRaw("TechType, GroupName, BrandName, SupplierName, ExpenseType")
                ->where('ClientId', $clientId)->distinct()->get();
            $mainData = [];
            foreach ($forecastData as $data) {
                array_push($mainData, [
                    $data->TechType,
                    $data->GroupName,
                    $data->BrandName,
                    $data->SupplierName,
                    $data->ExpenseType,
                    $data->current_quarter_payment ?? '0',
                    $data->next_quarter_payment ?? '0',
                    $data->current_fy ?? '0',
                    $data->fy_plus_1 ?? '0',
                    $data->fy_plus_2 ?? '0',
                    $data->fy_plus_3 ?? '0',
                    $data->fy_plus_4 ?? '0'
                ]);
            }
            $response['Data'] = $mainData;
            $response['Revenue'] = $revenue;
            $response['ActiveTechWithBudgetQTY'] = $dataQuality->ActiveAssetsWithBudgetQTY ?? 0;
            $response['ActiveTechWithoutBudgetQTY'] = $dataQuality->ActiveAssetsWithoutBudgetQTY ?? 0;
            $response['ActiveTechWithBudgetSum'] = $dataQuality->ActiveAssetsWithBudgetSum ?? 0;
            $response['ActiveTechWithoutBudgetSum'] = $dataQuality->ActiveAssetsWithoutBudgetSum ?? 0;
            $response['ActiveTechWithoutRenewalQty'] = $dataQuality->ActiveAssetsWithRenewalQTY ?? 0;
            $response['ActiveTechWithoutRenewalSum'] = $dataQuality->ActiveAssetsWitoutRenewalBudgetSum ?? 0;
            return $response;
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function key(int $clientId): string
    {
        return "cache:client:{$clientId}:dashboard:it_performence:five_year_forecast";
    }

    public function ttl(): int
    {
        return 86400; // 24 hours in seconds
    }
}
