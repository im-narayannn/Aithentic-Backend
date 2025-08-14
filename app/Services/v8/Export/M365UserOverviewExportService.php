<?php

namespace App\Services\v8\Export;

class M365UserOverviewExportService implements ExportServiceInterface
{
    public function parse($request, string $moduleName, int $limit, int $offset): array
    {
        $exportParam = ['limit' => $limit, 'offset' => $offset, 'ClientId' => $request->ClientId];
        $request->ExportParams = $exportParam;
        // Connector report data fetching logic
        $data = app('App\Services\v8\ConnectorReport')->getAction('userReport', $request);
        $response = [];
        foreach ($data as $item) {
            $response[] = [
                'Description' => $item->SkuPartNumber ?? '-',
                'AssetId' => $item->AssetId ?? '-',
                'TotalUsed' => $item->Total ?? '-',
                '0-60Days' => $item->last_60days ?? '-',
                '61-90Days' => $item->last_90days ?? '-',
                '>90Days' => $item->old_90days ?? '-',
            ];
        }
        return $response;
    }

    public function getHeadings(string $moduleName): array
    {
        return [
            'Description',
            'AssetId',
            'Total Used',
            '0-60 Days',
            '61-90 Days',
            '>90 Days',
        ];
    }
}
