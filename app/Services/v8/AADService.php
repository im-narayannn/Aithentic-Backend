<?php

declare(strict_types=1);

namespace App\Services\v8;

use App\Exceptions\CustomException;
use App\Jobs\v8\SendAIdentifyWebhook;
use App\Services\v8\BaseService;
use Illuminate\Http\Request;
use App\Services\Traits\v8\ConnectorTrait;
use App\Repository\Connectors\AADRepository;
use App\Utils\SortHandler;
use App\Repository\Connectors\Columns\AADColumns;
use App\Services\Traits\v8\AADTrait;
use ZipArchive;
use App\Models\DataSource;

// FIXME: AAD means Aithentic Asset Discovery, not Aidentify.
/**
 * Service class to handle AAD related operations
 */
class AADService extends BaseService
{
    use ConnectorTrait, AADTrait;

    /**
     * Repository to handle AAD related database operations.
     */
    private AADRepository $aadRepository;

    /**
     * Brand product ID for AAD.
     */
    private int $aadbrandProductId;

    /**
     * Worker ID associated with the client and brand product.
     *
     * @var int
     */
    private int $aadworkerId;

    /**
     * Client ID of the authenticated user.
     *
     * @var int
     */
    private readonly int $clientId;

    /**
     * Timestamp for the current request.
     */
    private int $timestamp;

    /**
     * Number of items to display per page.
     */
    protected $perPage = 50;

    /**
     * Constructor to initialize necessary dependencies and authorization.
     */
    public function __construct(AADRepository $aadRepository)
    {
        $this->initAuth();
        $this->aadRepository = $aadRepository;
        $this->aadbrandProductId = $this->aadRepository->getAADBrandProductId();
        $this->clientId = $this->getClientId();
        $this->aadworkerId = $this->getWorkerId(
            clientId: $this->clientId,
            brandProductId:$this->aadbrandProductId
        );
        $this->timestamp = now('UTC')->timestamp;
    }

    public function getAssetListing(Request $req)
    {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->search;
            $sort = empty($req?->sort)
            ? []
            : SortHandler::getMultiSortClauses(
                sortPayload: $req->sort,
                allowedColumns: AADColumns::getSelectedAssetSearchedColumns(),
                defaultColumn: 'uuid',
                defaultDirection: 'asc'
            );

            return $this->aadRepository->getAssetListing(
                clientId: $this->clientId,
                workerId: $this->aadworkerId,
                perPage: $perPage,
                search : $searchInput,
                sortClauses : $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getAADHardwareDetails(Request $req)
    {
        try {
            $data = $this->aadRepository->getAADHardwareData(
                uuid: $req->uuid,
                clientId: $this->clientId,
                workerId: $this->aadworkerId,
            );

            $biosMapping = AADColumns::biosMappingColumns();
            $processorMapping = AADColumns::processorMappingColumns();
            $diskMapping = AADColumns::diskMappingColumns();

            $sectionData = array_fill_keys([
                'bios', 'processor', 'disks', 'memory', 'storage', 'videos', 'sounds', 'slots', 'ports', 'controllers'
            ], []);

            foreach ($data as $asset) {
                $sectionData['bios'][] = $this->extractSection($asset, $biosMapping);
                $sectionData['processor'][] = $this->extractSection($asset, $processorMapping);
                $sectionData['disks'][] = $this->extractSection($asset, $diskMapping);
            }

            return $sectionData;
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getAADNetworkDetails(Request $req)
    {
        try {
            $data = $this->aadRepository->getAADHardwareData(
                uuid: $req->uuid,
                clientId: $this->clientId,
                workerId: $this->aadworkerId,
            );

            $sort = $sort = getSorting($req->sort, 'adaptername', 'asc');

            $networkColumns = [];

            foreach ($data as $item) {
                $sections = $this->extractNetworkSections($item);

                foreach ($sections as $section) {
                    // Only keep the section if at least one value is NOT null
                    if (collect($section)->filter()->isNotEmpty()) {
                        $networkColumns[] = $section;
                    }
                }
            }
            return $this->sortExtractedData($networkColumns, $sort['Column'], $sort['Value']);
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getAADSoftwareDetails(Request $req)
    {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->search;
            $sort = SortHandler::getSortClause(
                sortPayload: $req->sort,
                allowedColumns: AADColumns::getSelectedSoftwareColumns(),
                defaultColumn: 'SipAadSoftware_Attributes.product_name',
                defaultDirection: 'asc'
            );

            return $this->aadRepository->getAADSoftwareData(
                clientId: $this->clientId,
                workerId: $this->aadworkerId,
                uuid: $req->uuid,
                itemTechId: $req->itemTechId,
                perPage: $perPage,
                search : $searchInput,
                sortClauses : $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getAADDeviceDetails(Request $req)
    {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);

            $sort = SortHandler::getSortClause(
                sortPayload: $req->sort,
                allowedColumns: AADColumns::getDeviceSeletcedColumns(),
                defaultColumn: 'SipAadHosts.uuid',
                defaultDirection: 'asc'
            );

            return $this->aadRepository->getAADDeviceData(
                clientId: $this->clientId,
                workerId: $this->aadworkerId,
                uuid: $req->uuid,
                itemTechId: $req->itemTechId,
                perPage: $perPage,
                sortClauses : $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    private function extractNetworkSections(object $item): array
    {
        $rows = [];

        foreach (get_object_vars($item) as $key => $value) {

            if (stripos($key, 'network_') !== 0) {
                continue;
            }

            $lastHyphenPos = strrpos($key, '-');

            if ($lastHyphenPos === false) {
                continue;
            }

            $groupKey = trim(substr($key, 0, $lastHyphenPos));
            $fieldName = strtolower(trim(substr($key, $lastHyphenPos + 1)));

            if (!isset($rows[$groupKey])) {
                $rows[$groupKey] = [];
            }

            $rows[$groupKey][$fieldName] = $value;
        }

        return array_values($rows);
    }

    private function sortExtractedData(array $data, string $column, string $direction = 'asc')
    {
        // Ensure the direction is valid (either 'asc' or 'desc')
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        // Apply sorting using usort
        usort($data, function ($a, $b) use ($column, $direction) {
            if (isset($a[$column]) && isset($b[$column])) {
                $cmp = strcmp($a[$column], $b[$column]);
                return $direction === 'asc' ? $cmp : -$cmp;
            }
            return 0;
        });

        return $data;
    }

    /**
     * Main handler to download installer, process files, zip, upload and return final URL.
     */
    public function downloadInstaller(Request $request) {
        try {
            $osType = $request->os;
            $installerType = $request->type; // 'agent' or 'agentless'

            $folderPaths = $this->generateFolderPaths();
            $clientTimestampPrefix = "{$this->clientId}_{$this->timestamp}_";

            $fileMapping = $this->getInstallerFileMapping($osType, $folderPaths, $installerType);
            $localFilePaths = [];

            // Download and optionally replace file contents
            foreach ($fileMapping['files'] as $file) {
                if (empty($file['s3Path'])) {
                    continue;
                }
                $s3Path = $file['s3Path'];
                $localPath = $this->getSpecificFolderPath($folderPaths['localStorageFolderPath'], "{$clientTimestampPrefix}{$file['name']}");

                $this->downloadFromS3AndSaveLocally($s3Path, $localPath);

                if (!empty($file['replacements'])) {
                    $this->applyReplacements($localPath, $file['replacements']);
                }

                $localFilePaths[] = $localPath;
            }

            // Create ZIP
            $zipFileName = "{$clientTimestampPrefix}Aithentic.zip";
            $zipPath = $this->getSpecificFolderPath($folderPaths['localStorageFolderPath'], $zipFileName);
            $this->createZip($localFilePaths, $zipPath, $clientTimestampPrefix);

            // Upload ZIP to S3
            $s3ZipPath = "{$folderPaths['junkFolderPath']}/{$clientTimestampPrefix}/Aithentic.zip";
            uploadObjectToS3($s3ZipPath, file_get_contents($zipPath));

            $localFilePaths[] = $zipPath;
            // Cleanup local files
            foreach ($localFilePaths as $file) {
                unlink($file);
            }

            // Log success
            updateDailyLogs("Installer ZIP created and uploaded", json_encode([
                'ClientId' => $this->clientId,
                'ZipPath' => $s3ZipPath,
            ]));

            SendAIdentifyWebhook::dispatch($this->clientId);
            return getObjectURLFromS3($s3ZipPath);
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    /**
     * This function is used to download a file from S3 and save it locally.
     */
    private function downloadFromS3AndSaveLocally($s3Path, $localPath) {
        $url = getObjectURLFromS3($s3Path);
        file_put_contents($localPath, file_get_contents($url));
    }

    /**
     * This function is used to apply replacements in the local file.
     */
    private function applyReplacements($filePath, array $replacements) {
        $content = file_get_contents($filePath);
        foreach ($replacements as $search => $replace) {
            $content = str_replace($search, $replace, $content);
        }
        file_put_contents($filePath, $content);
    }

    /**
     * This function is used to generate folder paths for the installer files.
     */
    private function getInstallerFileMapping($osType, $folderPaths, $installerType) {
        $userId = auth('api')->user()->UserId;
        $envIndex = config('app.env_index');

        if (!$envIndex) {
            throw new CustomException("Environment index not configured.");
        }

        $clientMetadata = "{$this->clientId}-{$userId}-{$envIndex}";
        $windowsInstaller = $installerType === 'agent' ? 'aithenticStandaloneScanner.exe' : 'aithentic.ps1';
        $generalConfig = 'aithentic.cfg';

        return match ($osType) {
            WINDOWS_OS => [
                'files' => [
                    [
                        'name' => $windowsInstaller,
                        's3Path' => $this->getSpecificFolderPath($folderPaths['installerFolderPath'], WINDOWS_OS, $windowsInstaller),
                        'replacements' => $installerType !== 'agent' ? ['{{CLIENT_DATA}}' => $clientMetadata] : [],
                    ],
                    $installerType !== 'agent' ? [] :
                        [
                            'name' => $generalConfig,
                            's3Path' => $this->getSpecificFolderPath($folderPaths['defaultFolderPath'], $generalConfig),
                            'replacements' => ['{{TAG}}' => $clientMetadata]
                        ],
                ],
            ],
            LINUX_OS => [
                'files' => [
                    ['name' => '', 's3Path' => '', 'replacements' => []]
                ],
            ],
            default => throw new CustomException("Unsupported OS type: {$osType}"),
        };
    }

    /**
     * This function is used to create a zip file from the given files.
     */
    private function createZip(array $files, $zipPath, $prefixToStrip) {
        $zip = new ZipArchive;
        $errorMessage = 'Failed to create zip file';

        if ($zip->open($zipPath, ZipArchive::CREATE) === true) {
            foreach ($files as $file) {
                $zip->addFile($file, str_replace($prefixToStrip, '', basename($file)));
            }
            $zip->close();
        } else {
            unlink($zipPath);
            $this->updateErrorLogs($errorMessage . ' createZipFile function');
            throw new CustomException($errorMessage);
        }
    }

    public function getSmartCreatedAssets($req)
    {
        try {
            $dataSourceNames = [
                DataSource::SOFTWARE_DATASOURCE_NAME,
                DataSource::HARDWARE_DATASOURCE_NAME,
            ];

            $sort = SortHandler::getSortClause(
                sortPayload: $req->Sort,
                allowedColumns: AADColumns::getSmartAssetSearchColumns(),
                defaultColumn: 'Tag',
                defaultDirection: 'asc'
            );

            $dataSourcesIds = getHelperFunctions()->getDatasource(
                $dataSourceNames,
                "DataSourceId"
            );

            $smartUserRoleId = $this->getSmartCreatorUserRoleId();
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->SearchInput;

            $exportParam = isset($req->ExportParams) ? $req->ExportParams : [];

            // Business logic would go here; for now return a dummy value
            return $this->aadRepository->getSmartAssets(
                clientId: $req->ClientId ?? $this->clientId,
                dataSourceIds: $dataSourcesIds,
                smartUserRoleId: $smartUserRoleId,
                perPage: $perPage,
                search: $searchInput,
                sortClauses: $sort,
                exportParams: $exportParam
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getCVESoftwareData($req) {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->SearchInput;
            $sort = SortHandler::getSortClause(
                sortPayload: $req->Sort,
                allowedColumns: AADColumns::getCVESoftwareDataSortColumns(),
                defaultColumn: 'CVSS',
                defaultDirection: 'desc'
            );

            $dataSourceId = getHelperFunctions()->getDatasource(
                [DataSource::SOFTWARE_DATASOURCE_NAME],
                "DataSourceId"
            )[0] ?? null;

            $this->aadworkerId = $this->getWorkerId(
                clientId: $req->ClientId ?? $this->clientId,
                brandProductId: $this->aadbrandProductId
            );
            $exportParam = isset($req->ExportParams) ? $req->ExportParams : [];

            return $this->aadRepository->getCVESoftwareData(
                brandProductId: $this->aadbrandProductId,
                clientId: $req->ClientId ?? $this->clientId,
                itemTechId: $req->ItemTechId,
                softwareDataSourceId : $dataSourceId,
                workerId : $this->aadworkerId,
                perPage: $perPage,
                search: $searchInput,
                sortClauses: $sort,
                exportParams: $exportParam
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getCVEComputerData($req) {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->SearchInput;
            $sort = SortHandler::getSortClause(
                sortPayload: $req->Sort,
                allowedColumns: AADColumns::getCVEComputerDataSortColumns(),
                defaultColumn: 'CVSS',
                defaultDirection: 'desc'
            );

            $dataSourceId = getHelperFunctions()->getDatasource(
                [DataSource::HARDWARE_DATASOURCE_NAME],
                "DataSourceId"
            )[0] ?? null;

            $this->aadworkerId = $this->getWorkerId(
                clientId: $req->ClientId ?? $this->clientId,
                brandProductId: $this->aadbrandProductId
            );
            $exportParam = isset($req->ExportParams) ? $req->ExportParams : [];

            return $this->aadRepository->getCVEComputerData(
                brandProductId: $this->aadbrandProductId,
                clientId: $req->ClientId ?? $this->clientId,
                itemTechId: $req->ItemTechId,
                hardwareDataSourceId : $dataSourceId,
                workerId : $this->aadworkerId,
                perPage: $perPage,
                search: $searchInput,
                sortClauses: $sort,
                exportParams: $exportParam
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getUnmatchableAssets(Request $req)
    {
        try {
            $pageType  = $req->Page ?? ''; // Page type "next" or "prev"
            $perPage   = $req->PerPage ?? 100; // Per page length

            $dataSource = getHelperFunctions()->getDatasource(
                [DataSource::HARDWARE_DATASOURCE_NAME],
                "DataSourceId"
            );
            $dataSourceId = $dataSource[0] ?? null;

            $response = [];
            if (is_null($req->Type) || $req->Type === "OCS") {
                $offset = (($req->OCSPage ?? 1) - 1) * $perPage;
                $ocsAssets = $this->aadRepository->getAADAssetsGrouped(
                    $this->clientId,
                    $this->aadworkerId,
                    $dataSourceId,
                    $perPage,
                    $offset,
                    $req
                );
                $response['OCSAssets'] = $ocsAssets['data']; // Exclude the last record
                $response['OCSHasMore'] = $ocsAssets['hasMore'];
            }

            if (is_null($req->Type) || $req->Type === "System") {
                $systemAssets = $this->getSystemAssetsGrouped(
                    $this->clientId,
                    $pageType,
                    $perPage,
                    $req
                );
                $response['SystemAssets'] = $systemAssets->slice(0, $perPage); // Exclude the last record
                $response['SystemHasMore'] = $systemAssets->count() > $perPage;
            }
            return $response;
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getUnmatchableDrilldownAssets(Request $req)
    {
        try {
            $itemTechId = $req->id ?? '';

            $dataSource = getHelperFunctions()->getDatasource(
                [DataSource::HARDWARE_DATASOURCE_NAME],
                "DataSourceId"
            );
            $dataSourceId = $dataSource[0] ?? null;

            if ($req->Type == "OCS") {
                return $this->aadRepository->getAADAssetsWithBrand(
                    $this->clientId,
                    $this->aadworkerId,
                    $dataSourceId,
                    $req
                );
            }

            if ($req->Type == "System") {
                return $this->getSystemAssetsWithBrand($req, $this->clientId, $itemTechId);
            }
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getAidentifyFilters(Request $req)
    {
        try {
            $tags = $this->aadRepository->getAidentifyTags(
                $this->clientId,
                $this->aadworkerId
            );

            $subnets = $this->aadRepository->getAidentifySubnets(
                $this->clientId,
                $this->aadworkerId
            );

            $brands = $this->aadRepository->getAidentifyBrands(
                $this->clientId,
                $this->aadworkerId
            );

            $macaddresses = $this->aadRepository->getAidentifyMacAddresses(
                $this->clientId,
                $this->aadworkerId
            );

            return [
                'Tags' => $tags,
                'subnet' => $subnets,
                'Brands' => $brands,
                'MacAddress' => $macaddresses,
            ];
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }
}

