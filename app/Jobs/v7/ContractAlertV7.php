<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Alerts\Alert;
use App\Models\Company\Company;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ContractAlertV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $companyIdTo;
    protected $companyIdFrom;
    protected $users;
    protected $partnerUsers;
    protected $clientIdFrom;
    protected $clientIdTo;
    protected $contractId;
    protected $contractIdReference;
    protected $alertTemplateId;

    /**
     * Create a contract alert.
     *
     * @return void
     */
    public function __construct($companyIdTo, $companyIdFrom, $partnerUsers, $users, $clientIdTo, $clientIdFrom, $contractId, $contractIdReference, $alertTemplateId)
    {
        $this->companyIdTo = $companyIdTo;
        $this->companyIdFrom = $companyIdFrom;
        $this->users = $users;
        $this->partnerUsers = $partnerUsers;
        $this->clientIdFrom = $clientIdFrom;
        $this->clientIdTo = $clientIdTo;
        $this->contractId = $contractId;
        $this->contractIdReference = $contractIdReference;
        $this->alertTemplateId = $alertTemplateId;
    }

    /**
     * get template for pending contract and send it to partners and to me
     *
     * @return void
     */
    public function handle()
    {
        $template = DB::table('AlertTemplate')->where('AlertTemplateId', $this->alertTemplateId)->first()->TemplateDesc;
        $companyName = Company::find($this->companyIdFrom)->CompanyName;
        foreach ($this->partnerUsers as $eachUser) {
            $isAlertPerimssion = checkAlertsPermission($eachUser, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                $alert = Alert::create([
                    'ClientId' => $this->clientIdTo,
                    'UserId' => $eachUser,
                    'AlertSourceTypeId' => $this->alertTemplateId,
                    'AlertType' => 'Response',
                    'EntityId' => $this->contractId,
                    'Content' => str_replace(['<Company>', '<Id>'], [$companyName, $this->contractIdReference], $template),
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
                $alertData = Alert::with('source')->where('AlertId', $alert->AlertId)->selectRaw('UserId ,AlertId ,ClientId ,AlertSourceTypeId, EntityId AS EI ,IsRead ,Content , AlertType,Status,UpdatedAt,CreatedAt')->first()->toArray();
                ExportFiles::dispatch(CONTRACT_ALERT, [], auth('api')->user(), CREATE, $eachUser, $alertData);
            }
        }

        $companyName = Company::find($this->companyIdTo)->CompanyName;
        foreach ($this->users as $eachUser) {
            $isAlertPerimssion = checkAlertsPermission($eachUser, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                $alert = Alert::create([
                    'ClientId' => $this->clientIdFrom,
                    'UserId' => $eachUser,
                    'AlertSourceTypeId' => $this->alertTemplateId,
                    'AlertType' => 'Response',
                    'EntityId' => $this->contractId,
                    'Content' => str_replace(['<Company>', '<Id>'], [$companyName, $this->contractIdReference], $template),
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
                $alertData = Alert::with('source')->where('AlertId', $alert->AlertId)->selectRaw('UserId ,AlertId ,ClientId ,AlertSourceTypeId, EntityId AS EI ,IsRead ,Content , AlertType,Status,UpdatedAt,CreatedAt')->first()->toArray();
                ExportFiles::dispatch(CONTRACT_ALERT, [] , auth('api')->user(), CREATE, $eachUser, $alertData);
            }
        }
    }

    public function failed(\Exception $e) {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
