<?php

namespace App\Services\v8\Modules\Exports\Services;

use App\Models\Contract\Contract;
use App\Models\Contract\ContractItemTech;
use App\Models\Technology\ItemTechView;
use App\Services\Traits\v8\TechnologyTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Exception;

/** php:S112 is Used to ignore the throw Generic exception sonar error
* @SuppressWarnings("php:S112")
*/
class TechExportService
{
    use TechnologyTrait;

    /**
     * @var int|null Client ID for export.
     * This is the ID of the client whose data is to be exported.
     */
    protected static $clientId;

    /**
     * @var array Filters for query.
     * Contains filters like 'brandId' or 'status' to refine the export query.
     */
    protected static $filters;

    /**
     * @var string Raw SQL query.
     * Holds the SQL query that fetches the export data, built dynamically.
     */
    protected static $rawquery;

    /**
     * @var object|null request for export.
     * This is the ID of the client whose data is to be exported.
     */
    protected static $request = null;

    public static $query;
    /**
     * Constructor.
     * Initializes the TechExportService instance.
     */
    public function __construct() { }

    /**
     * Main export method.
     *
     * @param int $clientId Client ID for export.
     * @param array $filters Additional query filters.
     * @return mixed Processed export data.
     * @throws Exception
     */
    public static function export($request, $limit, $offset)
    {
        self::$request = $request;
        try {
            DB::statement("SET SESSION group_concat_max_len = 2048");
            $itemTechId = property_exists(self::$request, 'ItemTechId') ? self::$request->ItemTechId : null;
            $baseQuery = ItemTechView::getAssetData(self::$request->ClientId, $itemTechId);

            return self::addFiltersAndSorting($baseQuery, self::$request, $limit, $offset);
        } catch (Exception $e) {
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->error("Error in TechExportService::export: " . $e->getMessage());
            throw $e;
        }
    }

    public static function addFiltersAndSorting($rawquery, $request, $limit, $offset)
    {
        try {
            self::$query = $rawquery;

            $itemTechIds = self::getContractItems($request);

            self::$query = self::addfilter(self::$query, $request, $itemTechIds);

            if (property_exists($request, 'filterModel') && count($request->filterModel)) {
                self::$query = self::applyAdvancedFilters($request, self::$query);
            }

            // Apply sorting
            self::$query = self::applySorting(self::$query, $request);
            return self::$query->orderBy('CreatedAt')
                ->limit($limit)
                ->offset($offset)
                ->get()
                ->toArray();

        } catch (Exception $e) {
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->error('Error during chunk processing: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            throw $e;
        }
    }

    /**
     * Get contract items based on the request.
     *
     * @param object $request
     * @return array
     */
    public static function getContractItems($req) {
        try {
            $contractIds = Contract::where('CompanyIdTo', $req->CompanyId)
                ->join('ContractType as ct', 'ct.ContractTypeId', '=', 'Contract.ContractTypeId')
                ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                ->where('ct.ClientRoleIdTo', $req->RoleId)
                ->pluck('ContractPermissionId', 'ContractId')->toArray();

            $contractItems = DB::table('ContractItemTech')
                            ->whereIn('ContractItemTechStatus', [
                                ContractItemTech::ACTIVE,
                                ContractItemTech::INACTIVE,
                                ContractItemTech::PENDING_INACTIVE,
                            ])
                            ->whereIn('ContractId', array_keys($contractIds))
                            ->get();

            $items = array();
            // get each contract with permission
            foreach ($contractIds as $contractId => $permissionId) {
                //get list of itemtechid from contract
                $itemTechId = $contractItems->where('ContractId', '=', $contractId)
                            ->pluck('ContractItemTechStatus', 'ItemTechId');
                //return multiple values as one contract can have multiple tech
                // associate permission with each itemtech
                foreach ($itemTechId as $techId => $status) {
                    $obj = new \stdClass;
                    $obj->Status = $status;
                    // check if there is already tech exists with permission read, then overwrite it
                    if ((array_key_exists($techId, $items) &&
                        $items[$techId]->Permission == 1) ||
                        !array_key_exists($techId, $items)
                        ) {
                        $obj->Permission = $permissionId;
                    } else {
                        $obj->Permission = 1;
                    }
                    $items[$techId] = $obj;
                }
            }
            return $items;
        } catch (Exception $e) {
            Log::info($e->getMessage());
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
}
