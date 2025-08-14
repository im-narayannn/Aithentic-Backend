<?php

namespace App\Services\v8\Export;

class M365SubscriptionOverviewExportService implements ExportServiceInterface
{
    public function parse($request, string $moduleName, int $limit, int $offset): array
    {
        $exportParam = ['limit' => $limit, 'offset' => $offset, 'ClientId' => $request->ClientId];
        $request->ExportParams = $exportParam;
        // Connector report data fetching logic
        $data = app('App\Services\v8\ConnectorReport')->getAction('productReport', $request);
        $response = [];
        foreach ($data as $item) {
            $response[] = [
                'Description' => $item->SkuPartNumber ?? '-',
                'AssetId' => $item->AssetId ?? '-',
                'BudgetPayment' => $item->BudgetPayment ?? '-',
                'CostType' => $item->CostType ?? '-',
                'PaymentPeriod' => $item->PaymentPeriod ?? '-',
                'PaymentType' => $item->PaymentType ?? '-',
                'EnabledLicenses' => $item->Enabled ?? '-',
                'Suspended' => $item->Suspended != 0 ? $item->Suspended : '-',
                'Warning' => $item->Warning != 0 ? $item->Warning : '-'
            ];
        }
        return $response;
    }

    public function getHeadings(string $moduleName): array
    {
        return [
            'Description',
            'AssetId',
            'BudgetPayment',
            'CostType',
            'PaymentPeriod',
            'PaymentType',
            'EnabledLicenses',
            'Suspended',
            'Warning'
        ];
    }
}
