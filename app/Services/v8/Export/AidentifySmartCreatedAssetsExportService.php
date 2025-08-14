<?php

namespace App\Services\v8\Export;

class AidentifySmartCreatedAssetsExportService implements ExportServiceInterface
{
    public function parse($request, string $moduleName, int $limit, int $offset): array
    {
        $exportParam = ['limit' => $limit, 'offset' => $offset];
        $request->ExportParams = $exportParam;

        // Connector report data fetching logic
        $data = app('App\Services\v8\AADService')->getSmartCreatedAssets($request);

        $response = [];
        foreach ($data as $item) {
            $response[] = [
                'Tag' => $item->Tag ?? '-',
                'Brand' => $item->Brand ?? '-',
                'Model/Product Name' => $item->ProductId ?? '-',
                'Mac Address' => $item->MacAddress ?? '-',
                'Product Version' => $item->ProductVersion ?? '-',
                'Asset Id' => $item->AssetId ?? '-',
                'Serial Number' => $item->SerialNumber ?? '-',
                'Host Name' => $item->HostName ?? '-',
            ];
        }
        return $response;
    }

    public function getHeadings(string $moduleName): array
    {
        return [
            'Tag',
            'Brand',
            'Model/Product Name',
            'Mac Address',
            'Product Version',
            'Asset Id',
            'Serial Number',
            'Host Name',
        ];
    }
}
