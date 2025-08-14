<?php

namespace App\Services\v8\ComponentCache\Components;

use App\Exceptions\CustomException;
use App\Services\v8\ComponentCache\ComponentCacheable;
use App\Services\v8\ComponentCache\Traits\ITPerformanceTrait;
use Illuminate\Support\Facades\DB;

class ITSpendForecast implements ComponentCacheable
{
    use ITPerformanceTrait;

    public function generate(int $clientId): array
    {
        try {
            $companyId   = $this->getCompanyId($clientId);
            $industry    = industry($companyId);
            $revenue     = $industry?->Revenue ?? 0;
            $dataQuality = $this->dataQualityBaseQuery($clientId);

            $forecastRows = $this->getForecastRows($clientId);
            $totals = $this->calculateTotals($forecastRows);

            $mainData = $this->transformRows($forecastRows, $revenue);

            $totalFY = $totals['FYYTD'] + $totals['FYForecast'];

            return [
                'Data'                         => $mainData,
                'groupedData'                  => $forecastRows->groupBy('TechType'),
                'totalFYYTD'                   => $totals['FYYTD'],
                'totalFYForecast'              => $totals['FYForecast'],
                'previousYearTotalSpend'       => $totals['previousYearTotalSpend'],
                'previousYearYTD'              => $totals['previousYearYTD'],
                'totalFY'                      => $totalFY,
                'totalPercentage'              => getPercentage($totalFY, $revenue),
                'totalPercentageChange'        => getPercentage(abs($totalFY - $totals['previousYearTotalSpend']), $totals['previousYearTotalSpend']),
                'totalPercentageChangeRevenue' => getPercentage(abs($totalFY - $totals['previousYearTotalSpend']), $revenue),
                'Revenue'                      => $revenue,
                'ActiveTechWithBudgetQTY'      => $dataQuality->ActiveAssetsWithBudgetQTY   ?? 0,
                'ActiveTechWithoutBudgetQTY'   => $dataQuality->ActiveAssetsWithoutBudgetQTY ?? 0,
                'ActiveTechWithBudgetSum'      => $dataQuality->ActiveAssetsWithBudgetSum   ?? 0,
                'ActiveTechWithoutBudgetSum'   => $dataQuality->ActiveAssetsWithoutBudgetSum ?? 0,
            ];
        } catch (\Throwable $e) {
            throw new CustomException($e->getMessage(), $e->getCode(), $e);
        }
    }

    private function getCompanyId(int $clientId)
    {
        return DB::table('CompanyClientLink')
            ->where('ClientId', $clientId)
            ->value('CompanyId');
    }

    private function getForecastRows(int $clientId)
    {
        return DB::table('v_it_spend_assets_fy')
            ->selectRaw("
                TechType,
                GroupName,
                SUM(ABS(COALESCE(SUBSTRING_INDEX(CAST(previous_year AS CHAR),  '.', -1) * BudgetPaymentValue,0))) as previousYearTotalSpend,
                SUM(ABS(COALESCE(SUBSTRING_INDEX(CAST(ytd_previous_year AS CHAR),'.', -1) * BudgetPaymentValue,0))) as previousYearYTD,
                SUM(ABS(COALESCE(SUBSTRING_INDEX(CAST(ytd AS CHAR),           '.', -1) * BudgetPaymentValue,0))) as FYYTD,
                SUM(ABS(COALESCE(SUBSTRING_INDEX(CAST(forecast AS CHAR),      '.', -1) * BudgetPaymentValue,0))) as FYForecast
            ")
            ->where('ClientId', $clientId)
            ->groupBy(['TechType', 'GroupName'])
            ->orderByRaw('TechType, GroupName')
            ->get();
    }

    private function calculateTotals($forecastRows)
    {
        return $forecastRows->reduce(fn($t, $r) => [
            'FYYTD'                 => $t['FYYTD']                 + $r->FYYTD,
            'FYForecast'            => $t['FYForecast']            + $r->FYForecast,
            'previousYearTotalSpend' => $t['previousYearTotalSpend'] + $r->previousYearTotalSpend,
            'previousYearYTD'       => $t['previousYearYTD']       + $r->previousYearYTD,
        ], ['FYYTD' => 0, 'FYForecast' => 0, 'previousYearTotalSpend' => 0, 'previousYearYTD' => 0]);
    }

    private function transformRows($forecastRows, $revenue)
    {
        $mainData = [];
        $groupedRows = $forecastRows->groupBy('TechType');
        foreach ($groupedRows as $techType => $rows) {
            $mainData[] = [$techType];
            $mainData = array_merge($mainData, $this->transformGroupRows($rows, $revenue));
        }
        return $mainData;
    }

    private function transformGroupRows($rows, $revenue)
    {
        $groupData = [];
        foreach ($rows as $row) {
            $groupData[] = $this->transformSingleRow($row, $revenue);
            $this->setRowPercentages($row, $revenue);
        }
        return $groupData;
    }

    private function transformSingleRow($row, $revenue)
    {
        $totalSpendCurrentYear = $row->FYYTD + $row->FYForecast;
        $change = $totalSpendCurrentYear - $row->previousYearTotalSpend;

        return [
            '         ' . $row->GroupName,
            $row->previousYearTotalSpend ?: '0',
            $row->previousYearYTD       ?: '0',
            $row->FYYTD                 ?: '0',
            $row->FYForecast            ?: '0',
            $this->getPercentageOfChange($totalSpendCurrentYear, $row->previousYearTotalSpend, $change),
            $change ? getPercentage(abs($change), $revenue) : '',
            $totalSpendCurrentYear ? getPercentage($totalSpendCurrentYear, $revenue) : '',
        ];
    }

    private function getPercentageOfChange($totalSpendCurrentYear, $previousYearTotalSpend, $change)
    {
        if ($totalSpendCurrentYear && $previousYearTotalSpend) {
            return getPercentage(abs($change), $previousYearTotalSpend);
        }
        if ($totalSpendCurrentYear || $previousYearTotalSpend) {
            return '100%';
        }
        return '';
    }

    private function setRowPercentages($row, $revenue)
    {
        $totalSpendCurrentYear = $row->FYYTD + $row->FYForecast;
        $change = $totalSpendCurrentYear - $row->previousYearTotalSpend;

        $row->percentageOfChange = $this->getPercentageOfChange($totalSpendCurrentYear, $row->previousYearTotalSpend, $change);
        $row->changePercentageOfRevenue = $change ? getPercentage(abs($change), $revenue) : '';
        $row->spendPercentageOfRevenue = $totalSpendCurrentYear ? getPercentage($totalSpendCurrentYear, $revenue) : '';
    }

    public function key(int $clientId): string
    {
        return "cache:client:{$clientId}:dashboard:it_performence:spend_forecast";
    }

    public function ttl(): int
    {
        return 86400; // 24 hours in seconds
    }
}
