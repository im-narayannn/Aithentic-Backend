<?php

namespace App\Jobs\v8\MetaDataAsset;

use App\Events\v8\UpdateUserInRealTime;
use App\Models\MetadataAssets\MetaDataAssetCreation;
use App\Models\MetadataAssets\MetaDataAssetTemp;
use App\Repository\MetaDataAssetCreationRepository;
use App\Repository\MetaDataAssetTempRepository;
use App\Services\Traits\v8\ValidateBulkUploadFileTrait;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ValidateTechnologyBulkAssets implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, ValidateBulkUploadFileTrait;

    /**
     * The batch ID for the job.
     *
     * @var string
     */
    protected $batchId;

    /**
     * The repository instance for MetaDataAssetTemp.
     *
     * @var \App\Repository\MetaDataAssetTempRepository
     */
    protected $metaDataRepo;

    /**
     * The repository instance for MetaDataAssetCreation.
     *
     * @var \App\Repository\MetaDataAssetCreationRepository
     */
    protected $metaDataAssetCreationRepo;

    /**
         * The client ID for the job.
         *
         * @var mixed
         */
        protected $clientId;

    /**
     * Indicates if this is the last batch.
     *
     * @var bool
     */
    protected $isLastBatch;

    /**
     * The meta request ID for the job.
     *
     * @var mixed
     */
    protected $metaRequestId;

    /**
     * The user ID for the job.
     *
     * @var mixed
     */
    protected $userId;

    /**
     * Create a new job instance.
     */
    public function __construct($batchId, $metaRequestId, $clientId, $userId, $isLastBatch)
    {
        $this->batchId = $batchId;
        $this->metaRequestId = $metaRequestId;
        $this->clientId = $clientId;
        $this->userId = $userId;
        $this->isLastBatch = $isLastBatch;
    }

    /**
     * Execute the job.
     */
    public function handle(
        MetaDataAssetCreationRepository $metaDataAssetCreationRepo,
        MetaDataAssetTempRepository $metaDataRepo
    ): void
    {
        try  {
            $this->metaDataAssetCreationRepo = $metaDataAssetCreationRepo;
            $this->metaDataRepo = $metaDataRepo;
            $assetsData = $this->metaDataRepo->getAssetsByBatchId($this->metaRequestId, $this->batchId);

            // Validate the assets data
            Log::channel(BULK_FILE_UPLOAD)->info('Validating technology bulk assets for batch ID: ' . $this->batchId);
            $this->metaDataRepo->updateStatus(
                $this->batchId,
                'ValidateBatchId',
                'ValidationStatus',
                MetaDataAssetTemp::STATUS_VALIDATING
            );
            $validated = $this->validateAssets($assetsData, $this->clientId, $this->userId);
            if ($validated) {
                Log::channel(BULK_FILE_UPLOAD)->info('Technology bulk assets validation successful for batch ID: ' . $this->batchId);
            } else {
                Log::channel(BULK_FILE_UPLOAD)->error('Technology bulk assets validation failed for batch ID: ' . $this->batchId);
            }
            if ($this->isLastBatch) {
                $this->metaDataAssetCreationRepo->updateStatus($this->metaRequestId, MetaDataAssetCreation::STATUS_VALIDATED);
                $metaAssetCreationRecord = $this->metaDataAssetCreationRepo->findBy('MetaDataAssetCreationId', $this->metaRequestId);
                $fileId = $metaAssetCreationRecord->FileId ?? null;
                UpdateUserInRealTime::dispatch(
                    $this->userId,
                    [
                        'event' => TECHNOLOGY_BULK_UPLOAD,
                        'meta_request_id' => $this->metaRequestId,
                        'file_id' => $fileId,
                        'status' => MetaDataAssetCreation::STATUS_VALIDATED,
                    ]
                );
                Log::channel(BULK_FILE_UPLOAD)->info('Last batch processed for technology bulk assets: ' . $this->batchId);
            }
        } catch (\Exception $e) {
            // Log the error message
            Log::channel(BULK_FILE_UPLOAD)->error('Error validating technology bulk assets: ' . $e->getMessage());
        }
    }
}
