<?php

namespace App\Repository;

use App\Models\MetadataAssets\MetaDataAssetTemp;
use Illuminate\Support\Facades\DB;

class MetaDataAssetTempRepository
{
    public function updateStatus($metaRequestId, $whereColumn, $updateColumn, $status)
    {
        return DB::table('MetaDataAssetTemp')
            ->where($whereColumn, $metaRequestId)
            ->update([$updateColumn => $status]);
    }

    /**
     * Main method to process updates in 1000-product batches.
     */
    public function processTechMappingsInBatches(int $metaRequestId): void
    {
        // Fetch distinct products in batches
        DB::table('MetaDataAssetTemp')
            ->where('MetaRequestId', $metaRequestId)
            ->where('Status', MetaDataAssetTemp::STATUS_PENDING)
            ->select('Product')
            ->distinct()
            ->orderBy('Product') // important for consistent batching
            ->chunk(BATCH_SIZE, function ($productChunk) use ($metaRequestId) {
                $products = $productChunk->pluck('Product')->toArray();

                $productMappings = $this->getProductMappings($products);

                if (!empty($productMappings)) {
                    $this->bulkUpdateTechMappings($metaRequestId, $productMappings->toArray());
                }
            });
    }

    /**
     * Get mapping from BrandProductMaster for given product IDs.
     */
    public function getProductMappings(array $products)
    {
        return DB::table('BrandProductMaster')
            ->whereIn('ProductId', $products)
            ->select('ProductId', 'TechTypesId', 'TechGroupId')
            ->get()
            ->keyBy('ProductId');
    }

    /**
     * Bulk update MetaDataAssetTemp using CASE statements.
     */
    public function bulkUpdateTechMappings(int $metaRequestId, array $productMappings): void
    {
        if (empty($productMappings)) {
            return;
        }

        $techTypeCases = '';
        $techGroupCases = '';
        $productIds = [];

        foreach ($productMappings as $productId => $mapping) {
            // Ensure only integers are used to prevent injection
            $techTypeId = (int) $mapping->TechTypesId;
            $techGroupId = (int) $mapping->TechGroupId;

            $productIds[] = $productId;
            $techTypeCases .= "WHEN '{$productId}' THEN $techTypeId ";
            $techGroupCases .= "WHEN '{$productId}' THEN $techGroupId ";
        }

        $placeholders = implode(', ', array_fill(0, count($productIds), '?'));

        $sql = "
            UPDATE MetaDataAssetTemp
            SET
                TechTypeId = CASE Product $techTypeCases END,
                TechGroupId = CASE Product $techGroupCases END
            WHERE MetaRequestId = ?
            AND Status = ?
            AND Product IN ($placeholders)
        ";

        $bindings = array_merge([$metaRequestId, MetaDataAssetTemp::STATUS_PENDING], $productIds);

        DB::update($sql, $bindings);
    }

    public function getDistinctTechGroups($metaRequestId)
    {
        return DB::table('MetaDataAssetTemp')
            ->where('MetaRequestId', $metaRequestId)
            ->whereNotNull('TechTypeId')
            ->whereNotNull('TechGroupId')
            ->select('TechTypeId', 'TechGroupId')
            ->distinct()
            ->orderBy('TechTypeId')
            ->orderBy('TechGroupId')
            ->get();
    }

    public function getChunkedAssetIds($metaRequestId, $techTypeId, $techGroupId, $chunkSize, $callback)
    {
        DB::table('MetaDataAssetTemp')
            ->where('MetaRequestId', $metaRequestId)
            ->where('TechTypeId', $techTypeId)
            ->where('TechGroupId', $techGroupId)
            ->select('MetaDataAssetTempId')
            ->orderBy('MetaDataAssetTempId')
            ->chunk($chunkSize, $callback);
    }

    public function getUnmappedAssetIds($metaRequestId)
    {
        return MetaDataAssetTemp::where('MetaRequestId', $metaRequestId)
        ->where(function ($query) {
            $query->whereNull('TechTypeId')
                  ->orWhereNull('TechGroupId');
        })
        ->pluck('MetaDataAssetTempId')
        ->toArray();
    }

    public function updateValidateBatchId(array $ids, int $batchId)
    {
        DB::table('MetaDataAssetTemp')
            ->whereIn('MetaDataAssetTempId', $ids)
            ->update(['ValidateBatchId' => $batchId]);
    }

    public function getGroupedValidateBatchId($metaRequestId)
    {
        return DB::table('MetaDataAssetTemp')
            ->where('MetaRequestId', $metaRequestId)
            ->where('Status', MetaDataAssetTemp::STATUS_PENDING)
            ->whereNotNull('ValidateBatchId')
            ->select('ValidateBatchId')
            ->distinct()
            ->get();

    }

    public function getAssetsByBatchId($metaRequestId, $batchId)
    {
        return DB::table('MetaDataAssetTemp')
        ->where('MetaRequestId', $metaRequestId)
        ->where('ValidateBatchId', $batchId)
        ->where('Status', MetaDataAssetTemp::STATUS_PENDING)
        ->get()
        ->map(fn($item) => (array) $item)
        ->toArray();
    }

    public function bulkUpdateMetaDataTemp(array $updates): void
    {
        if (empty($updates)) {
            return;
        }

        $table = 'MetaDataAssetTemp';
        $ids = array_column($updates, 'MetaDataAssetTempId');

        $statusCases = '';
        $validationStatusCases = '';

        foreach ($updates as $row) {
            $id = (int) $row['MetaDataAssetTempId'];
            $status = addslashes($row['Status']);
            $validationStatus = addslashes($row['ValidationStatus']);

            $statusCases .= "WHEN {$id} THEN '{$status}' ";
            $validationStatusCases .= "WHEN {$id} THEN '{$validationStatus}' ";
        }

        $idsList = implode(',', $ids);

        $sql = "
            UPDATE {$table}
            SET
                Status = CASE MetaDataAssetTempId {$statusCases} END,
                ValidationStatus = CASE MetaDataAssetTempId {$validationStatusCases} END
            WHERE MetaDataAssetTempId IN ({$idsList})
        ";

        DB::statement($sql);
    }

    public function getValidationSummaryData($request, $metaRequestId)
    {
        // Centralized filtering logic
        $applyFilters = function ($query) use ($request, $metaRequestId) {
            return $query
                ->when(isset($request->TechTypesId),
                    fn($q) => $q->where('temp.TechTypeId', $request->TechTypesId),
                    fn($q) => $q->whereNull('temp.TechTypeId')
                )
                ->when(isset($request->TechGroupId),
                    fn($q) => $q->where('temp.TechGroupId', $request->TechGroupId),
                    fn($q) => $q->whereNull('temp.TechGroupId')
                )
                ->where('temp.MetaRequestId', $metaRequestId);
        };

        // Base query with necessary joins
        $baseQuery = DB::table('MetaDataAssetTemp as temp')
            ->leftJoin('MetaDataValidationMessageLink as link', 'link.MetaDataAssetTempId', '=', 'temp.MetaDataAssetTempId')
            ->leftJoin('AssetValidationMessage as msg', 'msg.AssetValidationMessageId', '=', 'link.AssetValidationMessageId');

        // Count of assets WITHOUT any validation issues (no severity)
        $withoutIssuesCount = (clone $baseQuery)
            ->tap($applyFilters)
            ->whereNull('msg.Severity')
            ->distinct('temp.MetaDataAssetTempId')
            ->count('temp.MetaDataAssetTempId');

        // Count of assets grouped by Severity
        $severityCounts = (clone $baseQuery)
            ->tap($applyFilters)
            ->whereNotNull('msg.Severity')
            ->select('msg.Severity', DB::raw('COUNT(DISTINCT temp.MetaDataAssetTempId) as Count'))
            ->groupBy('msg.Severity')
            ->pluck('Count', 'Severity');

        return [
            'without_issues_count' => $withoutIssuesCount,
            'severity_counts' => $severityCounts,
        ];
    }

    public function paginateValidatedAssets($request, $metaData)
    {
        return MetaDataAssetTemp::with(['errors'])
        ->when(isset($request->TechTypesId), fn($query) => $query->where('TechTypeId', $request->TechTypesId), fn($query) => $query->whereNull('TechTypeId'))
        ->when(isset($request->TechGroupId), fn($query) => $query->where('TechGroupId', $request->TechGroupId), fn($query) => $query->whereNull('TechGroupId'))
        ->where('MetaRequestId', $metaData->MetaDataAssetCreationId)
        ->when(!empty($request->warnings), function ($query) use ($request) {
            $query->whereHas('errors', function ($q) use ($request) {
                $q->where('AssetValidationMessage.Severity', 'Warning')
                  ->whereIn('AssetValidationMessage.AssetValidationMessageId', $request->warnings);
            });
        })
        ->when(!empty($request->errors), function ($query) use ($request) {
            $query->whereHas('errors', function ($q) use ($request) {
                $q->where('AssetValidationMessage.Severity', 'Error')
                  ->whereIn('AssetValidationMessage.AssetValidationMessageId', $request->errors);
            });
        })->filterByType($request->filterType ?? 'all');
    }
}
