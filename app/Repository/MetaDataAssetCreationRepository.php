<?php

namespace App\Repository;

use App\Models\MetadataAssets\MetaDataAssetCreation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MetaDataAssetCreationRepository
{

    protected $model;
    protected $s3Client;

    /**
     * Create a new class instance.
     */
    public function __construct(MetaDataAssetCreation $model)
    {
        $this->model = $model;
    }

    public function create(array $data): ?MetaDataAssetCreation
    {
        return $this->model->create($data);
    }

    /**
     * Find a MetaDataAsset by any column.
     *
     * @param string $column The column name to search by.
     * @param mixed $value The value to search for.
     * @return MetaDataAsset|null
     */
    public function findBy(string $column, $value): ?MetaDataAssetCreation
    {
        return $this->model->where($column, $value)->first();
    }
    

    public function getValidatedFileById($fileId): ?MetaDataAssetCreation
    {
        return $this->model->where('FileId', $fileId)->where('MetaDataAssetCreationStatus', $this->model::STATUS_VALIDATED)->first();
    }


    public function updateStatus(string $metaId, string $status): bool
    {
        return $this->model->where('MetaDataAssetCreationId', $metaId)->update(['MetaDataAssetCreationStatus' => $status]);
    }

    public function getAssetValidationSummaryQueryBuilder($metaRequestId)
    {
        // Step 1: CTE - ValidationSummary
        $validationSummary = DB::table('MetaDataAssetTemp as mdat')
            ->leftJoin('MetaDataValidationMessageLink as mvml', 'mdat.MetaDataAssetTempId', '=', 'mvml.MetaDataAssetTempId')
            ->leftJoin('AssetValidationMessage as avm', 'mvml.AssetValidationMessageId', '=', 'avm.AssetValidationMessageId')
            ->where('mdat.MetaRequestId', $metaRequestId)
            ->select(
                'mdat.MetaDataAssetTempId',
                'mdat.TechGroupId',
                'mdat.TechTypeId as TechTypesId', // 👈 alias here
                'mdat.Status',
                DB::raw('MAX(CASE WHEN avm.Severity = "Error" THEN 1 ELSE 0 END) AS HasError'),
                DB::raw('MAX(CASE WHEN avm.Severity = "Warning" THEN 1 ELSE 0 END) AS HasWarning'),
                DB::raw('IF(COUNT(avm.Severity) = 0, 1, 0) AS IsValid')
            )
            ->groupBy('mdat.MetaDataAssetTempId', 'mdat.TechGroupId', 'mdat.TechTypeId', 'mdat.Status');

        // Step 2: CTE - AggregatedSummary
        $aggregatedSummary = DB::table(DB::raw("({$validationSummary->toSql()}) as vs"))
            ->mergeBindings($validationSummary)
            ->select(
                'vs.TechGroupId',
                'vs.TechTypesId', // 👈 used throughout
                DB::raw('COUNT(*) AS `Total Quantity`'),
                DB::raw('SUM(vs.HasError) AS `With Errors`'),
                DB::raw('SUM(vs.HasWarning) AS `With Warnings`'),
                DB::raw('SUM(vs.IsValid) AS `Ready for Import`'),
                DB::raw('COUNT(DISTINCT vs.Status) AS DistinctStatusCount'),
                DB::raw('MAX(vs.Status) AS MaxStatus'),
                DB::raw('SUM(CASE WHEN vs.HasError = 0 AND vs.HasWarning = 0 THEN 1 ELSE 0 END) AS CleanAssets')
            )
            ->groupBy('vs.TechGroupId', 'vs.TechTypesId');

        // Step 3: Final Select with Joins for Labels
        return DB::table(DB::raw("({$aggregatedSummary->toSql()}) as a"))
            ->mergeBindings($aggregatedSummary)
            ->leftJoin('TechGroup as tg', 'a.TechGroupId', '=', 'tg.TechGroupId')
            ->leftJoin('TechTypes as tt', 'a.TechTypesId', '=', 'tt.TechTypesId') // ✅ join matches
            ->select(
                DB::raw("IFNULL(tt.TechType, 'Unknown') AS `Tech Type`"),
                DB::raw("IFNULL(tg.GroupName, 'Unknown') AS `Tech Group`"),
                'a.TechGroupId',
                'a.TechTypesId', // ✅ final return key is TechTypesId
                DB::raw('a.`With Errors`'),
                DB::raw('a.`With Warnings`'),
                DB::raw('a.`Ready for Import`'),
                DB::raw('a.`Total Quantity`'),
                DB::raw("
                    CASE
                        WHEN a.DistinctStatusCount = 1 AND a.MaxStatus = 'Imported' THEN 'Imported'
                        WHEN a.DistinctStatusCount = 1 AND a.MaxStatus = 'Validated' AND a.CleanAssets = a.`Total Quantity` THEN 'Ready for Import'
                        WHEN a.DistinctStatusCount = 1 THEN a.MaxStatus
                        ELSE 'Pending'
                    END AS `Status`
                ")
            );
    }



}
