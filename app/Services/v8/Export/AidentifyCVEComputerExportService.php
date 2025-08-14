<?php

namespace App\Services\v8\Export;

class AidentifyCVEComputerExportService implements ExportServiceInterface
{
    public function parse($request, string $moduleName, int $limit, int $offset): array
    {
        $exportParam = ['limit' => $limit, 'offset' => $offset];
        $request->ExportParams = $exportParam;

        // Connector report data fetching logic
        $data = app('App\Services\v8\AADService')->getCVEComputerData($request);

        $response = [];
        foreach ($data as $item) {
            $response[] = [
                'Computer' => $item->HARDWARE_NAME ?? '-',
                'Asset Id' => $item->AssetId ?? '-',
                'Publisher' => $item->PUBLISHER ?? '-',
                'Software Name' => $item->SOFTWARE_NAME ?? '-',
                'Version' => $item->VERSION ?? '-',
                'CVSS' => $item->CVSS ?? '-',
                'CVE' => $item->CVE ?? '-',
                'Link' => $item->LINK ?? '-'
            ];
        }
        return $response;
    }

    public function getHeadings(string $moduleName): array
    {
        return [
            'Computer',
            'Asset Id',
            'Publisher',
            'Software Name',
            'Version',
            'CVSS',
            'CVE',
            'Link'
        ];
    }
}
