<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Alerts\Alert;
use App\Models\User\UserClientLink;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AssetLimitNotificationV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $clientId;
    protected $limitValue;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($clientId, $limitValue)
    {
        $this->clientId = $clientId;
        $this->limitValue = $limitValue;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $loggedInUsers = UserClientLink::where('ClientId', $this->clientId)->pluck('ClientId', 'UserId')->toArray();
        $template = DB::table('AlertTemplate')
            ->where('AlertTemplateId', Alert::SPECIFIC_ASSET_LIMIT_ALERT)
            ->first()
            ->TemplateDesc;
        foreach ($loggedInUsers as $userId => $clientId) {
            $isAlertPermission = checkAlertsPermission($userId, ASSETS_ALERTS);
            if ($isAlertPermission) {
                $alert = Alert::create([
                    'ClientId' => $clientId,
                    'UserId' => $userId,
                    'AlertSourceTypeId' => Alert::SPECIFIC_ASSET_LIMIT_ALERT,
                    'AlertType' => 'Change',
                    'EntityId' => 0,
                    'isRead' => 0,
                    'Content' => str_replace(['<LimitValue>'], [$this->limitValue], $template),
                    'Status' => 'Active',
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
                $data = Alert::with('source')
                    ->where('AlertId', $alert->AlertId)
                    ->selectRaw(
                        'UserId,
                        AlertId,
                        ClientId,
                        AlertSourceTypeId,
                        EntityId as EI,
                        IsRead,
                        Content,
                        AlertType,
                        Status,
                        UpdatedAt,
                        CreatedAt'
                    )
                    ->first()
                    ->toArray();
                ExportFiles::dispatch(TECHNOLOGY_ALERT, [], $userId, CREATE, $userId, $data);
            }
        }
    }

    public function failed(Exception $e)
    {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
