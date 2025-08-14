<?php


namespace App\Services\v8\Connectors;

use App\Exceptions\CustomException;
use App\Repository\Connectors\Columns\AADColumns;
use App\Repository\Connectors\Columns\IntuneColumns;
use App\Services\v8\BaseService;
use App\Services\Traits\v8\ConnectorTrait;
use App\Utils\SortHandler;
use App\Repository\Connectors\IntuneRepository;

/**
 * Service class to handle Intune related operations
 */
class IntuneService extends BaseService {

    use ConnectorTrait;

    /**
     * Repository to handle Intune related database operations.
     */
    private IntuneRepository $intuneRepository;

    /**
     * Brand product ID for Intune.
     */
    private int $intuneBrandProductId;

    /**
     * Worker ID associated with the client and brand product.
     *
     * @var int
     */
    private readonly int $intuneWorkerId;

    /**
     * Client ID of the authenticated user.
     *
     * @var int
     */
    private readonly int $clientId;

    /**
     * Number of items to display per page.
     */
    protected $perPage = 50;

    /**
     * Constructor to initialize necessary dependencies and authorization.
     */
    public function __construct(IntuneRepository $intuneRepository) {
        $this->initAuth();
        $this->intuneRepository = $intuneRepository;
        $this->intuneBrandProductId = $this->intuneRepository->getIntuneBrandProductId();
        $this->clientId = $this->getClientId();
        $this->intuneWorkerId = $this->getWorkerId(
            clientId: $this->clientId,
            brandProductId: $this->intuneBrandProductId
        );
    }

    public function getAssetListing($data) {
        try {
            $perPage = getHelperFunctions()->getPerPage($data);
            $searchInput = $data?->search;
            $sort = empty($data?->sort)
                ? []
                : SortHandler::getMultiSortClauses(
                    sortPayload: $data->sort,
                    allowedColumns: IntuneColumns::getIntuneSearchableColumns(),
                    defaultColumn: 'hostName',
                    defaultDirection: 'asc'
                );
            return $this->intuneRepository->getAssetListing(
                clientId: $this->clientId,
                workerId: $this->intuneWorkerId,
                itemTechId: $data->itemTechId,
                perPage: $perPage,
                search: $searchInput,
                sortClauses: $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getIntuneHardwareDetails($data) {

        $data = $this->intuneRepository->getHardwareDetails(
            clientId: $this->clientId,
            workerId: $this->intuneWorkerId,
            itemTechId: $data->itemTechId,
            deviceId: $data->deviceId,
        );

        $biosMapping = AADColumns::biosMappingColumns();
        $processorMapping = AADColumns::processorMappingColumns();
        $diskMapping = AADColumns::diskMappingColumns();
        $storageMapping = AADColumns::storageMappingColumns();

        $sectionData = array_fill_keys([
            'bios', 'processor', 'disks', 'memory', 'storage', 'videos', 'sounds', 'slots', 'ports', 'controllers'
        ], []);

        foreach ($data as $asset) {
            $sectionData['bios'][] = $this->extractSection($asset, $biosMapping);
            $sectionData['processor'][] = $this->extractSection($asset, $processorMapping);
            $sectionData['disks'][] = $this->extractSection($asset, $diskMapping);
            $sectionData['storage'][] = $this->extractSection($asset, $storageMapping);
        }
        return $sectionData;
    }

    public function getIntuneSoftwareDetails($data) {
        $perPage = getHelperFunctions()->getPerPage($data);
        $searchInput = $data?->search;
        $sort = SortHandler::getSortClause(
            sortPayload: $data->sort,
            allowedColumns: IntuneColumns::getIntuneSoftwareSortColumns(),
            defaultColumn: 'SipIntuneDetectedApp.display_name',
            defaultDirection: 'asc'
        );

        return $this->intuneRepository->getAADSoftwareData(
            clientId: $this->clientId,
            workerId: $this->intuneWorkerId,
            itemTechId: $data->itemTechId,
            deviceId: $data->deviceId,
            perPage: $perPage,
            search: $searchInput,
            sortClauses: $sort
        );
    }
}
