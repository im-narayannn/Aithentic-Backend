<?php

namespace App\Services\v8\Export;

class AidentifyCVESoftwareExportService implements ExportServiceInterface
{
    public function parse($request, string $moduleName, int $limit, int $offset): array
    {
        $exportParam = ['limit' => $limit, 'offset' => $offset];
        $request->ExportParams = $exportParam;

        // Connector report data fetching logic
        $data = app('App\Services\v8\AADService')->getCVESoftwareData($request);

        $response = [];
        foreach ($data as $item) {
            $response[] = [
                'Publisher' => $item->PUBLISHER ?? '-',
                'Software Name' => $item->SOFTWARE_NAME ?? '-',
                'Asset Id' => $item->AssetId ?? '-',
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
            'Publisher',
            'Software Name',
            'Asset Id',
            'Version',
            'CVSS',
            'CVE',
            'Link'
        ];
    }
}
