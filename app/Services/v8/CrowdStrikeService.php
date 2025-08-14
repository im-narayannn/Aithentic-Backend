<?php

declare(strict_types=1);

namespace App\Services\v8;

use App\Exceptions\CustomException;
use App\Repository\Connectors\Columns\CrowdStikeColumns;
use App\Services\v8\BaseService;
use App\Services\Traits\v8\ConnectorTrait;
use App\Repository\Connectors\CrowdStrikeRepository;
use App\Utils\SortHandler;
use Illuminate\Http\Request;

/**
 * Service class to handle AAD related operations
 */
class CrowdStrikeService extends BaseService
{
    use ConnectorTrait;

    /**
     * Repository to handle AAD related database operations.
     */
    private CrowdStrikeRepository $crowdStrikeRepository;

    /**
     * Brand product ID for CrowdStrike.
     */
    private int $crowdStrikeBrandProductId;

    /**
     * Worker ID for the current request.
     *
     * @var int
     */
    private int $workerId;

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
    public function __construct(CrowdStrikeRepository $crowdStrikeRepository)
    {
        $this->initAuth();
        $this->crowdStrikeRepository = $crowdStrikeRepository;
        $this->crowdStrikeBrandProductId = $this->crowdStrikeRepository->getBrandProductId();
        $this->clientId = $this->getClientId();
        $this->workerId = $this->getWorkerId(
            clientId: $this->clientId,
            brandProductId:$this->crowdStrikeBrandProductId
        );
    }

    public function getAssetListing($req)
    {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->search;
            $sort = empty($req?->sort)
            ? []
            : SortHandler::getMultiSortClauses(
                sortPayload: $req->sort,
                allowedColumns: CrowdStikeColumns::getCrowdStrikeSearchableColumns(),
                defaultColumn: 'hostName',
                defaultDirection: 'asc'
            );

            return $this->crowdStrikeRepository->getAssetListing(
                clientId: $this->clientId,
                workerId: $this->workerId,
                itemTechId: $req->input('itemTechId'),
                perPage: $perPage,
                search : $searchInput,
                sortClauses : $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getCrowdStrikeHardwareDetails(Request $req)
    {
        try {
            $data = $this->crowdStrikeRepository->getHardwareDetails(
                clientId: $this->clientId,
                workerId: $this->workerId,
                itemTechId: $req->input('itemTechId'),
                deviceId: $req->input('deviceId')
            );

            $sectionData = array_fill_keys([
                'bios', 'processor', 'disks', 'memory', 'storage', 'videos', 'sounds', 'slots', 'ports', 'controllers'
            ], []);

            foreach ($data as $asset) {
                $bios['SMANUFACTURER'] = $asset->system_manufacturer;
                $bios['SMODEL'] = $asset->system_product_name;
                $bios['BMANUFACTURER'] = $asset->bios_manufacturer;
                $bios['BVERSION'] = $asset->bios_version;
                $sectionData['bios'][] = $bios;
            }

            return $sectionData;
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }
}
