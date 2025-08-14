<?php

namespace App\Repository\Technology;

use Illuminate\Support\Facades\DB;
use App\Exceptions\CustomException;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Database\QueryException;
use App\Repository\BaseRepository;
use App\Models\Technology\BulkAssetUploadTracker;
use App\Models\Technology\CostTypeAttribute;
use App\Models\Technology\ItemTech;
use App\Models\Technology\ItemTechAttributes;
use App\Models\Technology\ItemTechHierarchy;
use App\Models\Technology\ItemTechLog;
use  App\Models\Technology\TechAttributes;
use App\Models\Technology\TechCost;
use App\Services\Traits\v8\TechnologyBulkAssetTraits;
use Illuminate\Database\Query\Builder;


class TechnologyRepository extends BaseRepository {

    use TechnologyBulkAssetTraits;

    // Hierarchy type constants
    public const HIERARCHY_TYPE_PARENT = 'parent';
    public const HIERARCHY_TYPE_CHILD = 'child';

    public function __construct() {
        $this->initializeConstants();
    }

    /**
     * Builds a base query for fetching ItemTech hierarchy (parent or child) based on the provided type.
     *
     * @param int $itemTechId The ID of the ItemTech to query relationships for.
     * @param int $clientId The client ID to filter by.
     * @param string $hierarchyType The type of hierarchy (self::HIERARCHY_TYPE_PARENT or self::HIERARCHY_TYPE_CHILD).
     * @return Builder The query builder instance.
     * @throws \InvalidArgumentException If hierarchyType is invalid.
     */
    public function getItemTechHierarchyBaseQuery(
        int|string|array $itemTechId,
        int|string $clientId,
        string $hierarchyType
    ): Builder {
        // Validate hierarchy type
        if (!in_array($hierarchyType, [self::HIERARCHY_TYPE_PARENT, self::HIERARCHY_TYPE_CHILD])) {
            throw new \InvalidArgumentException(
                "Invalid hierarchy type: {$hierarchyType}. Use HIERARCHY_TYPE_PARENT or HIERARCHY_TYPE_CHILD."
            );
        }

        // Normalize $itemTechId to an array
        $itemTechIds = is_array($itemTechId) ? $itemTechId : [$itemTechId];

        // Determine column and join field based on hierarchy type
        $column = $hierarchyType === self::HIERARCHY_TYPE_PARENT
            ? 'ItemTechChildId'
            : 'ItemTechParentId';

        $joinColumn = $hierarchyType === self::HIERARCHY_TYPE_PARENT
            ? 'ItemTechParentId'
            : 'ItemTechChildId';

        // Build the base query
        return DB::table('ItemTechHierarchy')
            ->whereIn($column, $itemTechIds)
            ->join(
                'ItemTech as it',
                'it.ItemTechId',
                '=',
                "ItemTechHierarchy.{$joinColumn}"
            )
            ->where('ItemTechHierarchy.ClientId', $clientId)
            ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
            ->where('it.ItemTechStatus', '<>', ItemTech::DELETED);
    }

    public function createBulkUploadTracker(array $data) {
        return BulkAssetUploadTracker::create($data);
    }

    /**
     * Retrieve a query builder for TechAttributes with optional status filtering and selected columns.
     *
     * @param array $statuses Status values to filter (default: [ACTIVE])
     * @param array $columns  Columns to select (default: ['*'])
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function techAttributesTable(array $statuses = [ACTIVE], array $columns = ['*']): \Illuminate\Database\Eloquent\Builder {
        return TechAttributes::select($columns)
            ->whereIn('TechAttributesStatus', $statuses);
    }

    public function costTypeAttributeTable(array $statuses = [ACTIVE], array $columns = ['*']): \Illuminate\Database\Eloquent\Builder {
        return CostTypeAttribute::select($columns)
            ->whereIn('Status', $statuses);
    }

    public function saveItemTechData(array $data): bool {
        try {
            return ItemTech::insert($data);
        } catch (QueryException $e) {
            $this->insertLogs('error', 'Bulk insert failed for ItemTech', [
                'error' => $e->getMessage(),
                'data_sample' => array_slice($data, 0, 2),
            ]);
            throw new CustomException(
                'Error inserting bulk ItemTech data.',
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    public function saveTechCostData(array $data): bool {
        try {
            return TechCost::insert($data);
        } catch (QueryException $e) {
            $this->insertLogs('error', 'Bulk insert failed for TechCost Table', [
                'error' => $e->getMessage(),
                'data_sample' => array_slice($data, 0, 2),
            ]);
            throw new CustomException(
                'Error inserting bulk TechCost data.',
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    public function manageBulkUploadTrackerTable(array $identifier, array $data): bool {
        try {
            return BulkAssetUploadTracker::updateOrCreate($identifier, array_merge($data, [
                'UpdatedAt' => now()
            ])) ? true : false;
        } catch (\Exception $e) {
            $this->insertLogs('error', 'BulkAssetUploadTracker failed', [
                'error' => $e->getMessage(),
                'identifier' => $identifier,
                'data' => $data
            ]);
            return false;
        }
    }

    public function getItemTechTable(array $conditions, array $columns = ['*']): \Illuminate\Database\Eloquent\Builder {
        return ItemTech::where($conditions)->select($columns);
    }

    public function getTechCostTable(array $conditions, array $columns = ['*']): \Illuminate\Database\Eloquent\Builder {
        return TechCost::where($conditions)->select($columns);
    }

    public function saveItemTechLogData(array $data): bool {
        try {
            return ItemTechLog::insert($data);
        } catch (QueryException $e) {
            $this->insertLogs('error', 'Bulk insert failed for ItemTechLog', [
                'error' => $e->getMessage(),
                'data_sample' => array_slice($data, 0, 2),
            ]);
            throw new CustomException(
                'Error inserting bulk ItemTechLog data.',
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    public function saveItemTechHierarchyData(array $data): bool {
        try {
            return ItemTechHierarchy::insert($data);
        } catch (QueryException $e) {
            $this->insertLogs('error', 'Bulk insert failed for ItemTechHierarchy', [
                'error' => $e->getMessage(),
                'data_sample' => array_slice($data, 0, 2),
            ]);
            throw new CustomException(
                'Error inserting bulk ItemTechHierarchy data.',
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }


    public function saveItemTechAttributesData(array $data): bool {
        try {
            return ItemTechAttributes::insert($data);
        } catch (QueryException $e) {
            $this->insertLogs('error', 'Bulk insert failed for ItemTechAttributes', [
                'error' => $e->getMessage(),
                'data_sample' => array_slice($data, 0, 2),
            ]);
            throw new CustomException(
                'Error inserting bulk ItemTechAttributes data.',
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }
}
