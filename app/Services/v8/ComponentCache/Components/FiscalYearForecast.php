<?php

namespace App\Services\v8\ComponentCache\Components;

use App\Exceptions\CustomException;
use App\Services\v8\ComponentCache\ComponentCacheable;
use App\Services\v8\ComponentCache\Traits\ITPerformanceTrait;
use Illuminate\Support\Facades\DB;

class FiscalYearForecast implements ComponentCacheable
{
    use ITPerformanceTrait;

    public function generate(int $clientId): array
    {
        try {
            $companyId = $this->getCompanyId($clientId);
            $dataQuality = $this->dataQualityBaseQuery($clientId);
            $revenue = $this->getRevenue($companyId);

            $forecastData = $this->getForecastData($clientId);
            $totals = $this->calculateTotals($forecastData);
            $mainData = $this->buildMainData($forecastData, $revenue);

            return $this->buildResponse(
                $mainData,
                $forecastData->groupBy('TechType'),
                $totals,
                $revenue,
                $dataQuality
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    private function getCompanyId(int $clientId)
    {
        return DB::table('CompanyClientLink')
            ->where('ClientId', $clientId)
            ->value('CompanyId');
    }

    private function getRevenue($companyId)
    {
        $industry = industry($companyId);
        return $industry ? $industry->Revenue : 0;
    }

    private function getForecastData(int $clientId)
    {
        return DB::table('v_it_pack_ytd_fy')
            ->selectRaw(
                'SUM(ABS(COALESCE(SUBSTRING_INDEX(CAST(YTD AS CHAR), ".", -1) * BudgetPaymentValue,0))) as FYYTD,
                            SUM(ABS(COALESCE(SUBSTRING_INDEX(CAST(Forecast AS CHAR), ".", -1) * BudgetPaymentValue,0))) as FYForecast,
                            TechType, GroupName'
            )
            ->orderByRaw("TechType ASC, GroupName ASC")
            ->groupByRaw("TechType, GroupName")
            ->where('ClientId', $clientId)
            ->get();
    }

    private function calculateTotals($forecastData)
    {
        $totalFYYTD = $forecastData->sum('FYYTD');
        $totalFYForecast = $forecastData->sum('FYForecast');
        return [
            'totalFYYTD' => $totalFYYTD,
            'totalFYForecast' => $totalFYForecast,
            'totalFY' => $totalFYForecast + $totalFYYTD,
        ];
    }

    private function buildMainData($forecastData, $revenue)
    {
        $groupedData = $forecastData->groupBy('TechType');
        $mainData = [];
        foreach ($groupedData as $key => $groupData) {
            $this->processGroupData($mainData, $key, $groupData, $revenue);
        }
        return $mainData;
    }

    private function processGroupData(array &$mainData, $key, $groupData, $revenue)
    {
        array_push($mainData, [$key]);
        foreach ($groupData as $value) {
            $fyTotal = $value->FYYTD + $value->FYForecast;
            $percentage = $fyTotal > 0 ? getPercentage($fyTotal, $revenue) : '';
            array_push($mainData, [
                '         ' . $value->GroupName,
                $value->FYYTD > 0 ? $value->FYYTD : '0',
                $value->FYForecast > 0 ? $value->FYForecast : '0',
                $fyTotal > 0 ? $fyTotal : '0',
                $percentage
            ]);
            $value->percentageOfRevenue = $percentage;
            $value->FYTotal = $fyTotal > 0 ? $fyTotal : '0';
        }
    }

    private function buildResponse(
        $mainData,
        $groupedData,
        $totals,
        $revenue,
        $dataQuality
    ) {
        return [
            'Data' => $mainData,
            'groupedData' => $groupedData,
            'totalFYYTD' => $totals['totalFYYTD'],
            'totalFYForecast' => $totals['totalFYForecast'],
            'totalFY' => $totals['totalFY'],
            'totalPercentage' => getPercentage($totals['totalFY'], $revenue),
            'Revenue' => $revenue,
            'ActiveTechQTY' => $dataQuality->ActiveAssetsOutFYCount ?? 0,
            'NonActiveTechQTY' => $dataQuality->InactiveAssetsInFYCount ?? 0,
            'ActiveTechSum' => $dataQuality->ActiveAssetsOutFYSum ?? 0,
            'NonActiveTechSum' => $dataQuality->InactiveAssetsInFYSum ?? 0,
            'ActiveTechWithBudgetQTY' => $dataQuality->ActiveAssetsWithBudgetQTY ?? 0,
            'ActiveTechWithoutBudgetQTY' => $dataQuality->ActiveAssetsWithoutBudgetQTY ?? 0,
            'ActiveTechWithBudgetSum' => $dataQuality->ActiveAssetsWithBudgetSum ?? 0,
            'ActiveTechWithoutBudgetSum' => $dataQuality->ActiveAssetsWithoutBudgetSum ?? 0,
        ];
    }

    public function key(int $clientId): string
    {
        return "cache:client:{$clientId}:dashboard:it_performence:fiscal_year_forecast";
    }

    public function ttl(): int
    {
        return 86400; // 24 hours in seconds
    }
}
