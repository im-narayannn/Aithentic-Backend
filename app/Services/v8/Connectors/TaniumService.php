<?php

namespace App\Services\v8\Connectors;

use App\Exceptions\CustomException;
use App\Repository\Connectors\Columns\TaniumColumns;
use App\Services\v8\BaseService;
use App\Services\Traits\v8\ConnectorTrait;
use App\Utils\SortHandler;
use App\Repository\Connectors\TaniumRepository;
use App\Models\DataSource;

/**
 * Service class to handle Intune related operations
 */
class TaniumService extends BaseService {

    use ConnectorTrait;

    /**
     * Repository to handle Intune related database operations.
     */
    private TaniumRepository $taniumRepository;

    /**
     * Brand product ID for Intune.
     */
    private int $taniumBrandProductId;

    /**
     * Worker ID associated with the client and brand product.
     *
     * @var int
     */
    private readonly int $taniumWorkerId;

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
    public function __construct(TaniumRepository $taniumRepository) {
        $this->initAuth();
        $this->taniumRepository = $taniumRepository;
        $this->taniumBrandProductId = $this->taniumRepository->getTaniumBrandProductId();
        $this->clientId = $this->getClientId();
        $this->taniumWorkerId = $this->getWorkerId(
            clientId: $this->clientId,
            brandProductId: $this->taniumBrandProductId
        );
    }

    public function getAssetListing($data) {
        try {
            $perPage = getHelperFunctions()->getPerPage($data);
            $searchInput = $data?->search;
            $dataSourcesId = getHelperFunctions()->getDatasource(
                [DataSource::TANIUM_HARDWARE_DATASOURCE_NAME],
                "DataSourceId"
            );
            $sort = empty($data?->sort)
                ? []
                : SortHandler::getMultiSortClauses(
                    sortPayload: $data->sort,
                    allowedColumns: TaniumColumns::getTaniumSelectedColumns(),
                    defaultColumn: 'sta.Id',
                    defaultDirection: 'desc'
                );
            return $this->taniumRepository->getAssetListing(
                clientId: $this->clientId,
                workerId: $this->taniumWorkerId,
                itemTechId: $data->itemTechId,
                dataSourceId : $dataSourcesId[0],
                perPage: $perPage,
                search: $searchInput,
                sortClauses: $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    /**
     * Function to get the Tanium report in detail based on the requested tab.
     * It checks the `TabName` in the request and maps it to the corresponding
     * method to retrieve the relevant report details (Hardware, Software, or Network).
     * If no matching tab is found, it returns null.
     */
    public function getTaniumReport($req)
    {
        try {
            $reportMethodMap = [
                "Hardware" => 'getTaniumHardwareDetails',
                "Software" => 'getTaniumSoftwareDetails',
                "Network" => 'getTaniumNetworkDetails'
            ];

            if (array_key_exists($req->TabName, $reportMethodMap)) {
                $methodToCall = $reportMethodMap[$req->TabName];
                return $this->$methodToCall($req, $this->taniumWorkerId);
            }

            return null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
