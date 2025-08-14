<?php

namespace App\Services\v8;

use App\Exceptions\CustomException;
use App\Models\DataSource;
use App\Models\DateFormat;
use App\Repository\Connectors\AADRepository;
use App\Repository\SuggestedMatch\SuggestedMatchRepository;
use App\Services\Traits\v8\ConnectorTrait;
use App\Services\Traits\v8\TechnologyBulkAssetTraits;
use App\Repository\Connectors\Columns\SuggestedMatchColumns;
use App\Services\Traits\v8\ProjectConstantTrait;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Exception;

/**
 * @SuppressWarnings("php:S112")
 */
class SuggestedMatchService
{

    use ConnectorTrait, TechnologyBulkAssetTraits, ProjectConstantTrait;

    protected $loggedInUser;
    protected $userId;
    protected $clientId;
    protected $response = [];
    protected $suggestedMatchRepo;
    protected $aadRepository;
    protected $aadBrandProductId;
    protected $workerId;
    protected $dataSourceId;
    protected $macAddressPlaceholder = MAC_ADDRESS;
    protected $serialNumberPlaceholder = SERIAL_NUMBER;
    protected $hostNamePlaceholder = HOSTNAME;
    protected $lastRunAt;
    protected $metaData;
    protected $jobId;

    public function __construct(SuggestedMatchRepository $suggestedMatchRepo, AADRepository $aadRepository)
    {
        $this->suggestedMatchRepo = $suggestedMatchRepo;
        $this->aadRepository = $aadRepository;
        $this->initializeConstants();
    }

    public function getAction($data, $action, $userId = null)
    {
        switch ($action) {
            case "getSuggestedMatchesListing":
                $this->response = $this->getSuggestedMatchesListing($data);
                break;
            case "processSuggestedMatches":
                $this->response = $this->processSuggestedMatches($userId);
                break;
            case "getSuggestedMatchesMetaStatus":
                $this->response = $this->getSuggestedMatchesMetaStatus($data);
                break;
            case "getFilterOptions":
                $this->response = $this->getFilterOptions($data);
                break;
            default:
                $this->response = null;
        }
        return $this->response;
    }

    /**
     * Retrieves suggested matches listing.
     * - If "Rerun" is passed, triggers the job manually.
     * - If no completed job found in metadata, triggers the job.
     * - Else fetches matched data from the existing table.
     *
     * @param  object  $data
     * @return mixed
     * @throws Exception
     */
    private function getSuggestedMatchesListing($data)
    {
        try {
            $this->getLoggedInUser();

            // Verify the DataSourceId
            $this->setDataSourceId($data->dataSourceId);

            // Check force rerun requested
            if (hasValue($data->Rerun)) {
                return $this->manuallyRunSuggestedMatchesJob(true);
            }

            // Check if data is already available
            $isDataAvailable = $this->suggestedMatchRepo
                ->getSuggestedMatchesMetaTable($this->clientId, $this->dataSourceId)
                ->where("JobStatus", COMPLETED)
                ->get();

            // If not, run the job
            if ($isDataAvailable->isEmpty()) {
                return $this->manuallyRunSuggestedMatchesJob();
            }

            // Otherwise return existing matched data
            return $this->suggestedMatchRepo->fetchSuggestedMatchFromTable(
                $data,
                $this->clientId
            );
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * Orchestrates the full process: fetch, delete old, and insert new suggested matches.
     *
     * This is the main entry point that handles the entire lifecycle of the suggested
     * matches update process:
     *   1. Authenticates the user.
     *   2. Fetches fresh match data from both source and core.
     *   3. Deletes any existing suggested matches dump data (SuggestedMatches Table).
     *   4. Inserts or updates the new data into the dump table (SuggestedMatches Table).
     */
    public function processSuggestedMatches(int $userId, $jobDetails = null)
    {
        $response = null;

        try {
            $startTime = now('UTC');

            // Extract job details
            $dataSourceId = $jobDetails['dataSourceId'];
            $isManuallyRun = $jobDetails['isManuallyRun'];

            // Step 1: Set user context
            $this->getLoggedInUser($userId);
            $this->logInfo("Started: ClientId={$this->clientId}, UserId={$this->userId}", [
                'StartTime' => $startTime
            ]);

            // Step 2: Set data source
            $this->setDataSourceId($dataSourceId);

            // Step 3: Check for existing running job
            if ($this->checkIfJobIsRunning()) {
                $this->logInfo("Skipped: Job already running for ClientId={$this->clientId}");
                return null;
            }

            // Step 4: Mark job as IN_PROGRESS
            $this->suggestedMatchRepo->updateMetaTable($this->clientId, $this->dataSourceId, IN_PROGRESS);
            $this->logInfo("Status: IN_PROGRESS for ClientId={$this->clientId}, DataSourceId={$this->dataSourceId}");

            // Step 5: Fetch meta
            $this->metaData = $this->suggestedMatchRepo
                ->getSuggestedMatchesMetaTable($this->clientId, $this->dataSourceId)
                ->first();

            if (!$this->metaData) {
                throw new CustomException("Stopped: No meta data found (ClientId={$this->clientId}, DataSourceId={$this->dataSourceId})");
            }

            $this->jobId = $this->metaData->Id;

            // Step 6: Process suggested matches
            $response = $this->processSuggestedMatchesFromSource();

            // Step 7: Mark job as completed
            $this->suggestedMatchRepo->updateMetaTable($this->clientId, $this->dataSourceId, COMPLETED, $startTime, $isManuallyRun);
            $this->logInfo("Completed: Updated {$response} records for ClientId={$this->clientId} in {$startTime->diffInSeconds(now('UTC'))} s");
        } catch (Exception $e) {
            $this->handleSuggestedMatchFailure('processSuggestedMatches', $e);
        }

        return $response;
    }



    /**
     * Processes suggested matches from the source.
     * This method performs the full lifecycle for source data:
     *   1. Retrieves suggested matches in paginated batches
     *   2. Deletes existing records from the dump table before inserting new data.
     *   3. Saves the newly fetched suggested matches into the dump table.
     *   4. Repeats fetching and saving until all data is processed.
     * @return void
     */
    private function processSuggestedMatchesFromSource()
    {
        try {
            $offset = 0;
            $perPage = 1000;
            $totalCount = 0;

            // Fetch the last run time from the metadata
            $this->lastRunAt = $this->metaData ? $this->metaData->LastRunAt : null;

            do {
                $paginationData = [
                    'perPage' => $perPage,
                    'offset' => $offset,
                    'lastRunAt' => $this->lastRunAt
                ];

                $sourceQuery = $this->getSourceQuery('AAD', $paginationData);
                $sourceCount = $sourceQuery->count();

                if ($sourceCount === 0) {
                    $this->logInfo("No source records to fetch for ClientId={$this->clientId}", ['offset' => $offset]);
                    break;
                }

                // Clear out old data from the dump table (if any)
                $this->deleteExistingDumpDataForSource($sourceQuery->get());

                $serialNumberFromCoreQuery = $this->suggestedMatchRepo
                    ->getSerialNumberForSystemAssets($this->clientId, $this->serialNumberPlaceholder);

                $sourceAndSystemJoinQuery = $this->suggestedMatchRepo
                    ->getSourceQueryJoiningWithSystemQuery($sourceQuery, $serialNumberFromCoreQuery, $this->clientId);

                $data = $this->suggestedMatchRepo->applySuggestedMatchesFiltersQuery($sourceAndSystemJoinQuery);
                $processedCount = $data->count();

                $this->logInfo("Batch evaluated", [
                    'perPage' => $perPage,
                    'offset' => $offset,
                    'fetched' => $sourceCount,
                    'matched' => $processedCount
                ]);

                $this->saveSuggestedMatches($data);

                $totalCount += $processedCount;

                $this->logInfo("Batch saved", [
                    'currentBatchSavedRecords' => $processedCount,
                    'totalProcessed' => $totalCount
                ]);

                $offset += $perPage;
            } while (true);

            return $totalCount;
        } catch (Exception $e) {
            $this->handleSuggestedMatchFailure('processSuggestedMatchesFromSource', $e);
            return null;
        }
    }

    private function getSourceQuery($type, array $paginationData)
    {
        switch ($type) {
            case 'AAD':
                $columnsFromQuery = SuggestedMatchColumns::getAADQueryColumns();
                $aliasColumns = SuggestedMatchColumns::getAliasSelectColumns(
                    $columnsFromQuery,
                    SuggestedMatchColumns::SOURCE_STANDARD_KEYS,
                    'Source_'
                );
                $this->getDataSourceAndWorkerId();

                $innerQuery = $this->aadRepository->buildBaseAssetQuery($this->clientId, $this->workerId, $this->dataSourceId, $paginationData);

                $response = DB::connection($this->sipConnection)
                    ->query()
                    ->fromSub($innerQuery, 'SOURCE_QUERY_1')
                    ->select(array_values($aliasColumns));
                break;
            case 'OCS':
                $response = 1;
                break;
            default:
                $response = null;
                break;
        }
        return $response;
    }

    private function getDataSourceAndWorkerId()
    {
        $this->aadBrandProductId = $this->aadRepository->getAADBrandProductId();
        $this->workerId = $this->getWorkerId(
            clientId: $this->clientId,
            brandProductId: $this->aadBrandProductId
        );
    }

    private function getSuggestedMatchesMetaStatus(array $data): \Illuminate\Support\Collection
    {
        $filters = [
            'ClientId' => $data['ClientId'],
            'DataSourceId' => $data['DataSourceId']
        ];

        // Retrieve the metadata status
        return $this->suggestedMatchRepo->getSuggestedMatchesMetaStatus($filters);
    }

    private function getFilterOptions($data)
    {
        try {
            // Get the logged-in user
            $this->getLoggedInUser();

            // Get invalid IP mask from the config
            $invalidIpMask = config('app.invalid_ip_mask');

            // Fetch and return filter options
            return $this->suggestedMatchRepo->getFilterOptions($this->clientId, $data->dataSourceId, $invalidIpMask);
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function manuallyRunSuggestedMatchesJob($isManuallyRun = false)
    {
        $lastRun = $this->suggestedMatchRepo->getSuggestedMatchesMetaTable($this->clientId, $this->dataSourceId)
            ->where('DataSourceId', $this->dataSourceId)
            ->value('ManuallyLastRunAt');

        $shouldRun = is_null($lastRun) || now()->diffInHours($lastRun) > 24;

        if ($shouldRun) {
            $this->executeSuggestedMatchesJob($isManuallyRun);
            return [
                'status' => Response::HTTP_ACCEPTED,
                'data' => [],
                'message' => __('message.data_processing')
            ];
        }

        return [
            'status' => Response::HTTP_OK,
            'data' => [],
            'message' => 'You have already run the job in the last 24 hours. Please try again later.'
        ];
    }

    private function executeSuggestedMatchesJob($isManuallyRun)
    {
        dispatch(function () use ($isManuallyRun) {
            Artisan::call('aithentic:ProcessSuggestedMatches', [
                'userId' => $this->userId,
                'dataSourceId' => $this->dataSourceId,
                'isManuallyRun' => $isManuallyRun
            ]);
        });
    }

    private function getLoggedInUser($userId = null)
    {
        if ($userId) {
            $this->loggedInUser = optional($this->suggestedMatchRepo->getClientByUserId($userId)) ?? throw new CustomException(
                'User not found',
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
            $this->userId = $this->loggedInUser->UserId;
            $this->clientId = $this->loggedInUser->ClientId;
        } else {
            $this->loggedInUser = optional(auth('api')->user()) ?? throw new CustomException(
                'User not found',
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
            $this->userId = $this->loggedInUser->UserId;
            $this->clientId = $this->loggedInUser->userClientLink->ClientId;
        }
    }

    private function logError($message)
    {
        Log::channel('suggested-matches')->error($message);
    }

    private function logInfo($message, array $context = [])
    {
        Log::channel('suggested-matches')->info($message, $context);
    }

    private function setDataSourceId($dataSourceId)
    {
        $this->dataSourceId = optional(
            $this->suggestedMatchRepo->getDataSourceTable($dataSourceId)->first()
        )->DataSourceId ?? throw new CustomException(
            'DataSourceId not found',
            Response::HTTP_UNPROCESSABLE_ENTITY
        );
    }

    private function deleteExistingDumpDataForSource($data)
    {
        if ($data->isEmpty()) {
            return;
        }

        $entityDataSourcePairs = $data
            ->map(fn($item) => [(int) $item->Source_EntityId, (int) $item->Source_DataSourceId])
            ->unique()
            ->values();

        if ($entityDataSourcePairs->isEmpty()) {
            return;
        }

        $pairPlaceholders = $entityDataSourcePairs->map(fn() => '(?, ?)')->implode(', ');
        $bindings = $entityDataSourcePairs->flatten()->all();

        $sql = "DELETE FROM SuggestedMatchesData WHERE (EntityId, DataSourceId) IN ($pairPlaceholders)";
        DB::statement($sql, $bindings);
    }

    private function saveSuggestedMatches($data)
    {
        try {
            if ($data->isNotEmpty()) {
                $arrayData = collect($data)->map(function ($item) {
                    $itemArray = (array) $item;
                    $itemArray['UpdatedBy'] = $this->userId;
                    $itemArray['JobId'] = $this->jobId ?? 1;
                    return $itemArray;
                });

                $this->suggestedMatchRepo->getSuggestedMatchesTable($this->clientId, $this->dataSourceId)
                    ->upsert(
                        $arrayData->toArray(),
                        ['EntityId', 'System_ItemTechId', 'DataSourceId'],
                        ['UpdatedBy' => $this->userId, 'UpdatedAt' => now('UTC')]
                    );
            }
        } catch (Exception $e) {
            $this->handleSuggestedMatchFailure('saveSuggestedMatches', $e);
            return null;
        }
    }

    private function handleSuggestedMatchFailure(string $functionName, Exception $e): void
    {
        $this->suggestedMatchRepo->updateMetaTable($this->clientId, $this->dataSourceId, FAILED);
        $this->logError("Status: FAILED for ClientId={$this->clientId}, DataSourceId={$this->dataSourceId}");
        $this->logError("Error in {$functionName} for Client {$this->clientId}: " . $e->getMessage());
    }

    private function checkIfJobIsRunning()
    {
        return $this->suggestedMatchRepo->getSuggestedMatchesMetaTable($this->clientId, $this->dataSourceId)
            ->where('JobStatus', IN_PROGRESS)
            ->where('UpdatedAt', '>=', now()->subHours(4)) // Check if the job is running within the last 4 hours
            ->exists();
    }
}
