<?php

namespace App\Jobs\v8\MetaDataAsset;

use App\Events\v8\QueueStatusPublishEvent;
use App\Models\MetadataAssets\MetaDataAssetCreation;
use App\Services\v8\Technology;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class ProcessMetaDataAssetChunkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $metaDataId;
    protected $isLastChunk;
    protected $request;
    protected $key = 'techBulkAsset:';

    /**
     * Create a new job instance.
     */
    public function __construct($metaDataId, $request, $isLastChunk)
    {
        $this->metaDataId = $metaDataId;
        $this->request = $request;
        $this->isLastChunk = $isLastChunk;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $response = $this->process($this->metaDataId, $this->request, $this->isLastChunk);

            if ($response && $this->isLastChunk) {
                Log::channel('bulk-asset-creation-job')->debug("MetaDataAsset record processed successfully in 'InProcess' status", [
                    'id' => $this->metaDataId,
                ]);

                // Mark the record as 'Published' upon successful processing
                $res = $this->complete($this->metaDataId);
                if ($res['success'] === true) {
                    Log::channel('bulk-asset-creation-job')->debug("MetaDataAsset record status updated to 'Published'", [
                        'id' => $this->metaDataId,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            MetaDataAssetCreation::where('MetaDataAssetCreationId', $this->metaDataId)
                ->update([
                    'MetaDataAssetCreationStatus' => 'Failed',
                    'Response' => [$e->getMessage()],
                ]);
            Log::channel('bulk-asset-creation-job')->error("Error processing MetaDataAsset record", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Process a MetaDataAsset by ID.
     *
     * @param int $metaId ID of the MetaDataAsset to process.
     * @return array Response after processing.
     */
    public function process($metaId, $data, $isLastChunk): array
    {
        $metaRecord = MetaDataAssetCreation::select('Response', 'CreatedBy')
                ->where('MetaDataAssetCreationId', $this->metaDataId)
                ->first();

        $metaDataResponse = !empty($metaRecord->Response) ? json_decode($metaRecord->Response, true) : [];
        // Update the status to 'InProcess'
        MetaDataAssetCreation::where('MetaDataAssetCreationId', $metaId)->update(['MetaDataAssetCreationStatus' => 'InProcess']);

        // Process the asset using the Technology service
        Log::channel('bulk-asset-creation-job')->debug("Record sent in create assets function");

        $response = Technology::createAssets(
            $data,
            $metaRecord->CreatedBy,
            $isLastChunk
        );

        $responseUpdated = Redis::get($this->key . $metaId . ':' . $data['ChunkIndex']);
        // Update the record's response if processing was successful
        if ($response && !$responseUpdated) {
            if (!empty($metaDataResponse) && is_array($metaDataResponse)) {
                $response = array_merge($metaDataResponse, $response);
            }
            Log::channel('bulk-asset-creation-job')->debug("Response updated for processed chunk", [
                'id' => $metaId,
                'chunkIndex' => $data['ChunkIndex']
            ]);
            Redis::set($this->key . $metaId . ':' . $data['ChunkIndex'], true);
            MetaDataAssetCreation::where('MetaDataAssetCreationId', $metaId)->update(['Response' => $response]);

        }

        return $response;
    }

    /**
     * Mark a MetaDataAsset as 'Published' after job completion.
     *
     * @param int $metaId ID of the MetaDataAsset to update.
     * @return array Status of the completion process.
     */
    public function complete($metaId): array
    {
        $prefix = config('database.redis.options.prefix');
        $pattern = $this->key . $metaId . ':*';

        $keys = Redis::keys($pattern);

        if (!empty($keys)) {
            // Remove the prefix before deleting
            $strippedKeys = array_map(fn($key) => str_replace($prefix, '', $key), $keys);

            Redis::del(...$strippedKeys); // Spread operator to pass multiple keys correctly
        }

        // Update the record's status to 'Published'
        MetaDataAssetCreation::where('MetaDataAssetCreationId', $metaId)->update(['MetaDataAssetCreationStatus' => 'Published']);

        // emit event for requestId
        $this->event($metaId);
        return ['success' => true];
    }

    private function event($metaId)
    {
        $userId = MetaDataAssetCreation::where('MetaDataAssetCreationId', $this->metaDataId)
                ->value('CreatedBy');
        broadcast(new QueueStatusPublishEvent($userId, $metaId));
    }
}
