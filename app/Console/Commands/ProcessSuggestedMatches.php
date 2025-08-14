<?php

namespace App\Console\Commands;

use App\Models\DataSource;
use App\Models\MatchedAssetsModel;
use App\Models\User\UserClientLink;
use App\Repository\SuggestedMatch\SuggestedMatchRepository;
use App\Services\Traits\v8\ProjectConstantTrait;
use App\Services\Traits\v8\AADTrait;
use App\Services\v8\SuggestedMatchService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Console\Command;
use Exception;

class ProcessSuggestedMatches extends Command
{

    use AADTrait, ProjectConstantTrait;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:ProcessSuggestedMatches {userId?} {dataSourceId?} {isManuallyRun?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = "Get latest suggested matches data and save into table";

    /**
     * Create a new command instance.
     *
     * @return void
     */
    protected $clientId;
    protected $userId = '';
    protected $macAddress = MAC_ADDRESS;
    protected $serialNumber = SERIAL_NUMBER;
    protected $hostName = HOSTNAME;
    protected $clientStartTime;
    protected $dataSourceId;
    protected $suggestedMatchRepo;
    protected $suggestedMatchService;
    protected $lastRun = null;
    protected $metaData = null;
    protected $isManuallyRun = null;

    public function __construct(SuggestedMatchRepository $suggestedMatchRepo, SuggestedMatchService $suggestedMatchService)
    {
        parent::__construct();
        $this->initializeConstants();
        $this->suggestedMatchRepo = $suggestedMatchRepo;
        $this->suggestedMatchService = $suggestedMatchService;
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $startTime = now('UTC');
        $executionResults = [];

        $this->logInfo('ProcessSuggestedMatches Command started', ['startTime' => $startTime]);

        // Determine target clients
        $clientIds = $this->getClientIds();

        // Fetch DataSourceId
        if (filled($this->argument('dataSourceId'))) {
            $this->dataSourceId = $this->argument('dataSourceId');
        } else {
            $this->logError('Command terminated due to missing DataSourceId for UserId: ' . $this->argument('userId') ?? '[]');
            return 1;
        }

        $this->logInfo('DataSourceId set', ['dataSourceId' => $this->dataSourceId]);

        if ($this->argument('isManuallyRun')) {
            $this->isManuallyRun = 1;
        }

        if ($clientIds && $clientIds->isNotEmpty()) {
            // Manual re-run for specific client
            $this->logInfo('Manual re-run: Client IDs fetched', ['clientIds' => $clientIds->toArray()]);

            $clientIds->each(function ($clientId) use (&$executionResults) {
                $executionResults[] = $this->processClient($clientId);
            });
        } else {
            // Automatic run: all active clients in chunks
            $this->logInfo('Auto run: Processing clients in chunks');

            DB::connection($this->sipConnection)
                ->table("{$this->apiDbName}.Client as c")
                ->join("{$this->sipDatabaseName}.SipAadClients as h", 'h.client_id', '=', 'c.ClientId')
                ->where("c.ClientStatus", ACTIVE)
                ->select('c.ClientId')   // Select only ClientId
                ->distinct()             // Ensure uniqueness
                ->orderBy('c.ClientId')
                ->chunk(100, function ($clients) use (&$executionResults) {
                    foreach ($clients as $client) {
                        $executionResults[] = $this->processClient($client->ClientId);
                    }
                });
        }

        $totalTime = now()->diffInSeconds($startTime) . 's';

        $this->logInfo('Command completed', [
            'totalExecutionTime' => $totalTime,
            'summary' => $executionResults
        ]);

        return 1;
    }

    private function logInfo($message, array $context = [])
    {
        Log::channel('suggested-matches')->info($message, $context);
    }

    private function logError($message)
    {
        Log::channel('suggested-matches')->error($message);
    }

    private function getClientIds()
    {
        $this->userId = filled($this->argument('userId')) ? $this->argument('userId') : null;

        // Case 1: If userId is provided, return a single clientId
        if ($this->userId) {
            $clientId = Db::table("{$this->apiDbName}.UserClientLink as ucl")
                ->where('UserId', $this->userId)
                ->value("ucl.ClientId");

            if ($clientId) {
                return collect([$clientId]);
            }
            return collect(); // userId passed but no client found
        }

        // Case 2: No userId — return null and handle chunking outside
        return null;
    }

    private function updateMetaTable($clientId, $dataSourceId, $status, $time = null, $isManuallyRun = null)
    {
        $this->getSuggestedMatchesMetaTable()
            ->updateOrInsert(
                ['ClientId' => $clientId, 'DataSourceId' => $dataSourceId],
                array_merge(
                    ['JobStatus' => $status],
                    $time ? ['LastRunAt' => $time] : [],
                    $isManuallyRun ? ['ManuallyLastRunAt' => $time] : []
                )
            );
    }

    private function processClient($clientId)
    {
        $this->clientId = $clientId;
        $this->userId = filled($this->argument('userId'))
            ? $this->argument('userId')
            : UserClientLink::where('ClientId', $clientId)->value('UserId');

        try {
            $updatedRecords = $this->suggestedMatchService->processSuggestedMatches($this->userId, [
                'dataSourceId' => $this->dataSourceId,
                'isManuallyRun' => $this->isManuallyRun,
            ]);

            if ($updatedRecords === null) {
                $this->logInfo("Skipped: No updates for client", ['clientId' => $clientId]);
                $updatedRecords = 0;
            }

            return [
                "Total {$updatedRecords} Records Updated For ClientId" => $clientId
            ];
        } catch (Exception $e) {
            $this->logError("Error processing Client ID: $clientId - {$e->getMessage()}");
            $this->updateMetaTable($clientId, $this->dataSourceId, FAILED);
            return [
                "Error for ClientId" => $clientId,
                "message" => $e->getMessage()
            ];
        }
    }
}
