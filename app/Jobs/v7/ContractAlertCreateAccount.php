<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Alerts\Alert;
use App\Models\Company\Company;
use App\Models\Contract\Contract;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ContractAlertCreateAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $roleId;
    protected $companyId;
    protected $clientId;
    protected $userId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($roleId, $companyId, $clientId, $userId)
    {
        $this->roleId = $roleId;
        $this->companyId = $companyId;
        $this->clientId = $clientId;
        $this->userId = $userId;
    }

    /**
     * find all pending contracts for current creating user and insert it in alerts table
     *
     * @return void
     */
    public function handle()
    {
        $contractTypeId = DB::table('ContractType')->where('ClientRoleIdTo', $this->roleId)->pluck('ContractTypeId')->toArray();
        $contracts = Contract::whereIn('ContractTypeId', $contractTypeId)->where(['CompanyIdTo' => $this->companyId, 'ContractStatusId' => Contract::PENDING])
                        ->select('ContractId', 'ContractIdReference', 'CompanyIdFrom')->get();

        $template = DB::table('AlertTemplate')->where('AlertTemplateId', Alert::CONTRACT_PENDING)->first()->TemplateDesc;
        foreach($contracts as $contract) {
            $companyName = Company::find($contract->CompanyIdFrom)->CompanyName;
            $isAlertPerimssion = checkAlertsPermission($this->userId, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                $alert = Alert::create([
                    'ClientId' => $this->clientId,
                    'UserId' => $this->userId,
                    'AlertSourceTypeId' => Alert::CONTRACT_PENDING,
                    'AlertType' => 'Response',
                    'EntityId' => $contract->ContractId,
                    'Content' => str_replace(['<Company>', '<Id>'], [$companyName, $contract->ContractIdReference], $template),
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
                $alertData = Alert::with('source')->where('AlertId', $alert->AlertId)->selectRaw('UserId ,AlertId ,ClientId ,AlertSourceTypeId, EntityId AS EI ,IsRead ,Content , AlertType,Status,UpdatedAt,CreatedAt')->first()->toArray();
                ExportFiles::dispatch(CONTRACT_ALERT, [] , auth('api')->user(), CREATE, $this->userId, $alertData);
            }
        }
    }

    public function failed(\Exception $e) {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
