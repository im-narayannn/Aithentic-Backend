<?php

namespace App\Jobs\v8\MetaDataAsset;

use App\Exceptions\CustomException;
use App\Jobs\v8\MetaDataAsset\ValidateTechnologyBulkAssets;
use App\Models\MetadataAssets\MetaDataAssetCreation;
use App\Models\MetadataAssets\MetaDataAssetTemp;
use App\Repository\MetaDataAssetCreationRepository;
use App\Repository\MetaDataAssetTempRepository;
use App\Services\Traits\v8\BulkUploadFileTrait;
use App\Utils\S3Utility;
use Aws\S3\S3Client;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Exception;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Bus;

// This job is dispatched to the 'default' Redis queue.
// Supervisor is configured to process the 'default' queue along with others.
// Config: connection => redis, queue => default, processes => 25, tries => 4, timeout => 7200.
class ProcessUploadedFileJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels, Dispatchable, BulkUploadFileTrait;

    protected $fileKey;
    protected $fileId;
    protected $metaDataAssetCreationRepo;
    protected $metaDataAssetTempRepo;
    protected $s3Utility;
    protected $s3Client;

    public function __construct($fileKey, $fileId)
    {
        $this->fileKey = $fileKey;
        $this->fileId = $fileId;
    }

    public function handle(
        S3Client $s3Client,
        MetaDataAssetCreationRepository $metaDataAssetCreationRepo,
        MetaDataAssetTempRepository $metaDataAssetTempRepo,
        S3Utility $s3Utility
    ) {
        try {
            $this->metaDataAssetCreationRepo = $metaDataAssetCreationRepo;
            $this->metaDataAssetTempRepo = $metaDataAssetTempRepo;
            $this->s3Utility = $s3Utility;
            $this->s3Client = $s3Client;
            $metaData = $this->metaDataAssetCreationRepo->findBy('FileId', $this->fileId);
            $metaRequestId = $metaData->MetaDataAssetCreationId;

            Log::channel(BULK_FILE_UPLOAD)->info("Processing uploaded file: {$this->fileKey}");

            $records = $this->s3Utility->readCsvRecordsFromStorage(S3_PRIVATE_BUCKET, $this->fileKey);

            $insertedRows = $this->insertInBatches($records, $metaRequestId, $metaData);

            // Processes asset assignments in chunks to avoid memory/timeouts.
            $this->assignTechTypeTechGroup($metaRequestId);

            Log::channel(BULK_FILE_UPLOAD)->info("File processed successfully: {$this->fileKey}, Rows: {$insertedRows}");

        } catch (Exception $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("Error processing file: {$this->fileKey}", [
                'error' => $e->getMessage(),
            ]);
            throw new CustomException('Error processing file: ' . $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function insertInBatches($recordArray, string $metaRequestId, $metaData): int
    {
        $preparedBatches = $this->prepareBatches($recordArray, $metaRequestId, $metaData);
        $rowCount = 0;

        foreach ($preparedBatches as $batch) {
            MetaDataAssetTemp::insert($batch);
            $rowCount += count($batch);
            Log::channel(BULK_FILE_UPLOAD)->info("Inserted batch into MetaDataAssetTemp", ['rows' => count($batch)]);
        }

        Log::channel(BULK_FILE_UPLOAD)->info("Total rows inserted into MetaDataAssetTemp", ['total' => $rowCount]);

        return $rowCount;
    }

    /**
     * Prepare batches of transformed rows for insertion.
     *
     * @param iterable $recordArray
     * @param string $metaRequestId
     * @param mixed $metaData
     * @return array
     */
    private function prepareBatches($recordArray, string $metaRequestId, $metaData): array
    {
        $batches = [];
        $batch = [];

        foreach ($recordArray as $row) {
            $batch[] = $this->transformRow($row, $metaRequestId, $metaData);

            if (count($batch) === BATCH_SIZE) {
                $batches[] = $batch;
                $batch = [];
            }
        }

        if (!empty($batch)) {
            $batches[] = $batch;
        }

        return $batches;
    }

    private function assignTechTypeTechGroup($metaRequestId)
    {
        try {
            // Step 1: Fetch distinct products
            $this->metaDataAssetTempRepo->processTechMappingsInBatches($metaRequestId);

            Log::channel(BULK_FILE_UPLOAD)->info("Updated technology type and group for MetaRequestId: {$metaRequestId}");

            $batchId = 1;
            $buffer = [];
            // Step 2: Get distinct tech type/group combinations
            $distinctGroups = $this->metaDataAssetTempRepo->getDistinctTechGroups($metaRequestId);

            // Step 3: Assign ValidateBatchId to matched tech groups
            foreach ($distinctGroups as $group) {
                $this->metaDataAssetTempRepo->getChunkedAssetIds(
                    $metaRequestId,
                    $group->TechTypeId,
                    $group->TechGroupId,
                    BATCH_SIZE,
                    function ($chunk) use (&$buffer, &$batchId) {
                        foreach ($chunk as $record) {
                            $buffer[] = $record->MetaDataAssetTempId;
                            if (count($buffer) === BATCH_SIZE) {
                                $this->metaDataAssetTempRepo->updateValidateBatchId($buffer, $batchId);
                                $batchId++;
                                $buffer = [];
                            }
                        }
                    }
                );
            }

            // After processing all tech type/group combinations, there may be some records left in the buffer
            // that did not reach the batch size; this code assigns a ValidateBatchId to those remaining records.
            if (!empty($buffer)) {
                $this->metaDataAssetTempRepo->updateValidateBatchId($buffer, $batchId);
                $batchId++;
                $buffer = [];
            }

            // Step 4: Assign ValidateBatchId to unmatched records (no TechType/TechGroup)
            $unmappedIds = $this->metaDataAssetTempRepo->getUnmappedAssetIds($metaRequestId);
            foreach (array_chunk($unmappedIds, BATCH_SIZE) as $chunk) {
                $this->metaDataAssetTempRepo->updateValidateBatchId($chunk, $batchId);
                $batchId++;
            }

            Log::channel(BULK_FILE_UPLOAD)->info("Assigned all ValidateBatchIds", [
                'metaRequestId' => $metaRequestId,
                'lastBatchId' => --$batchId
            ]);

            // Step 5: Dispatch validation jobs
            $groupedValidateBatchId = $this->metaDataAssetTempRepo->getGroupedValidateBatchId($metaRequestId);
            $metaData = $this->metaDataAssetCreationRepo->findBy('MetaDataAssetCreationId', $metaRequestId);
            $this->metaDataAssetCreationRepo->updateStatus($metaRequestId, MetaDataAssetCreation::STATUS_VALIDATING);

            $clientId = $metaData->ClientId;
            $userId = $metaData->CreatedBy;
            $batchCount = $groupedValidateBatchId->count();

            $chain = [];
            foreach ($groupedValidateBatchId as $index => $batch) {
                $isLastBatch = $index === $batchCount - 1;
                $chain[] = new ValidateTechnologyBulkAssets(
                    $batch->ValidateBatchId,
                    $metaRequestId,
                    $clientId,
                    $userId,
                    $isLastBatch
                );
            }
            Bus::chain($chain)->dispatch();
        } catch (Exception $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("Error assigning tech type/group and batch ID", [
                'error' => $e->getMessage()
            ]);
            throw new CustomException('Error assigning technology type/group and batch ID: ' . $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}

