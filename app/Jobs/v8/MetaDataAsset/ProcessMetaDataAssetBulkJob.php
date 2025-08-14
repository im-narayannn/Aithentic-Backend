<?php

namespace App\Jobs\v8\MetaDataAsset;

use App\Models\MetadataAssets\MetaDataAssetCreation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

class ProcessMetaDataAssetBulkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $metaDataId;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($metaDataId)
    {
        $this->metaDataId = $metaDataId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $record = MetaDataAssetCreation::select('MetaDataAssetCreationId', 'Data', 'QueuePriority')
                ->where('MetaDataAssetCreationId', $this->metaDataId)
                ->where('MetaDataAssetCreationStatus', 'Draft')
                ->first();

            // Update status to 'Queueing' immediately after picking
            MetaDataAssetCreation::where('MetaDataAssetCreationId', $record->MetaDataAssetCreationId)
                ->update(['MetaDataAssetCreationStatus' => 'Queueing']);
            Log::channel('bulk-asset-creation-job')->debug("Record Updated to 'Queueing' status with ID: {$record->MetaDataAssetCreationId}");
            $this->prepareJobs($record);
        } catch (\Throwable $e) {
            Log::channel('bulk-asset-creation-job')->error("Error processing MetaDataAsset record", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Prepares jobs for processing MetaDataAsset records.
     */
    private function prepareJobs($record)
    {
        $jobs = [];
        $requestData = json_decode($record->Data, true);
        $requestDataChunks = array_chunk($requestData['Data'], 50);
        $lastChunkIndex = count($requestDataChunks) - 1;

        foreach ($requestDataChunks as $index => $chunk) {

            $isLastChunk = ($index === $lastChunkIndex);
            $requestForOneChunk = [
                'Data' => $chunk,
                'MetaDataId' => $record->MetaDataAssetCreationId,
                'ChunkIndex' => $index
            ];

            if (isset($requestData['UI'])) {
                $requestForOneChunk += [
                    'UI' => false,
                    'ClientId' => $requestData['ClientId'],
                    'UserId' => $requestData['UserId']
                ];
            }

            $jobs[] = new ProcessMetaDataAssetChunkJob(
                $record->MetaDataAssetCreationId,
                $requestForOneChunk,
                $isLastChunk
            );
        }

        if (!empty($jobs)) {
            Bus::chain($jobs)->onQueue($record->QueuePriority)->dispatch();
        }
    }
}
