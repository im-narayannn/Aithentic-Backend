<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Mail\CancelContractRequest;
use App\Models\Alerts\Alert;
use App\Models\Alerts\SourceType;
use App\Models\Company\Company;
use App\Models\Company\CompanyClientLink;
use App\Models\Template as ModelsTemplate;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class ContractCancelJobV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $user;

    protected $clientFrom;

    protected $contract;

    protected $action;

    protected $partner;

    /**
     * @var int
     */
    protected $companyId;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $clientFrom, $partnerTo, $contract, $companyId, $action)
    {
        $this->user = $userId;
        $this->clientFrom = $clientFrom;
        $this->contract = $contract;
        $this->partner = $partnerTo;
        $this->action = $action;
        $this->companyId = $companyId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $companyName = Company::find($this->companyId)->CompanyName;
        if($this->action == 'CancelRequest')
        {
            $template = DB::table('AlertTemplate')
                ->where('AlertSourceTypeId', Alert::CONTRACT_CANCEL_REQUEST)
                ->first()->TemplateDesc;
            $isAlertPerimssion = checkAlertsPermission($this->partner, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                $alert = Alert::create([
                    'ClientId' => $this->contract->ClientIdTo,
                    'UserId' => $this->partner,
                    'AlertSourceTypeId' => SourceType::CONTRACT_CANCEL_REQUEST,
                    'AlertType' => 'Response',
                    'EntityId' => $this->contract->ContractId,
                    'Content' => str_replace(['<Company>', '<ContractId>'], [$companyName, $this->contract->ContractIdReference], $template),
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
            }
            $template = ModelsTemplate::where('Type', 'requestcancelcontract')->first();
            Mail::send(new CancelContractRequest($this->contract->ContractId, $this->contract->ContractIdReference, $companyName, $template, $this->partner, $this->action));
        } else if($this->action == 'AcceptRequest') {
            $template = DB::table('AlertTemplate')
                ->where('AlertSourceTypeId', Alert::CONTRACT_CANCELLED)
                ->first()->TemplateDesc;
            $isAlertPerimssion = checkAlertsPermission($this->partner, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                $alert = Alert::create([
                    'ClientId' => $this->contract->ClientIdTo,
                    'UserId' => $this->partner,
                    'AlertSourceTypeId' => Alert::CONTRACT_CANCELLED,
                    'AlertType' => 'Response',
                    'EntityId' => $this->contract->ContractId,
                    'Content' => str_replace(['<Company>', '<ContractId>'], [$companyName, $this->contract->ContractIdReference], $template),
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
            }
            $template = ModelsTemplate::where('Type', 'cancelcontract')->first();
            Mail::send(new CancelContractRequest($this->contract->ContractId, $this->contract->ContractIdReference, $companyName, $template, $this->partner, $this->action));
        } else if($this->action == 'WithdrawRequest') {
            $template = DB::table('AlertTemplate')
                ->where('AlertSourceTypeId', Alert::CONTRACT_CANCEL_WITHDRAW)
                ->first()->TemplateDesc;
            $isAlertPerimssion = checkAlertsPermission($this->partner, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                $alert = Alert::create([
                    'ClientId' => $this->contract->ClientIdTo,
                    'UserId' => $this->partner,
                    'AlertSourceTypeId' => Alert::CONTRACT_CANCEL_WITHDRAW,
                    'AlertType' => 'Response',
                    'EntityId' => $this->contract->ContractId,
                    'Content' => str_replace(['<Company>', '<ContractId>'], [$companyName, $this->contract->ContractIdReference], $template),
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
            }
            $template = ModelsTemplate::where('Type', 'withdrawcancelcontract')->first();
            Mail::send(new CancelContractRequest($this->contract->ContractId, $this->contract->ContractIdReference, $companyName, $template, $this->partner, $this->action));
        } else if($this->action == 'DeclineRequest') {
            $template = DB::table('AlertTemplate')
                ->where('AlertSourceTypeId', Alert::DECLINE_CANCEL_REQUEST)
                ->first()->TemplateDesc;
            $isAlertPerimssion = checkAlertsPermission($this->partner, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                $alert = Alert::create([
                    'ClientId' => $this->contract->ClientIdTo,
                    'UserId' => $this->partner,
                    'AlertSourceTypeId' => Alert::DECLINE_CANCEL_REQUEST,
                    'AlertType' => 'Response',
                    'EntityId' => $this->contract->ContractId,
                    'Content' => str_replace(['<Company>', '<ContractId>'], [$companyName, $this->contract->ContractIdReference], $template),
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
            }
            $template = ModelsTemplate::where('Type', 'declinecancelcontract')->first();
            Mail::send(new CancelContractRequest($this->contract->ContractId, $this->contract->ContractIdReference, $companyName, $template, $this->partner, $this->action));
        } else if($this->action == 'WithdrawContract') {
            $template = DB::table('AlertTemplate')
                ->where('AlertSourceTypeId', Alert::CONTRACT_WITHDRAW)
                ->first()->TemplateDesc;
            $clientId = CompanyClientLink::where('CompanyId', $this->contract->CompanyIdTo)->first()->ClientId;
            //$users = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
            if($this->contract->ReceivingUserIdTo) {
                $isAlertPerimssion = checkAlertsPermission($this->contract->ReceivingUserIdTo, CONTRACT_ALERTS);
                if($isAlertPerimssion) {
                    $alert = Alert::create([
                        'ClientId' => $clientId,
                        'UserId' => $this->contract->ReceivingUserIdTo,
                        'AlertSourceTypeId' => Alert::CONTRACT_WITHDRAW,
                        'AlertType' => 'Response',
                        'EntityId' => $this->contract->ContractId,
                        'Content' => str_replace(['<Company>', '<ContractId>'], [$companyName, $this->contract->ContractIdReference], $template),
                        'CreatedAt' => Carbon::now('UTC'),
                        'UpdatedAt' => Carbon::now('UTC')
                    ]);
                }
            }
            $template = ModelsTemplate::where('Type', 'withdrawcontract')->first();
            Mail::send(new CancelContractRequest($this->contract->ContractId, $this->contract->ContractIdReference, $companyName, $template, $this->partner, $this->action));
        } else if($this->action == 'DeclineContract') {
            $template = ModelsTemplate::where('Type', 'declinecontract')->first();
            Mail::send(new CancelContractRequest($this->contract->ContractId, $this->contract->ContractIdReference, $companyName, $template, $this->partner, $this->action));
        } else if($this->action == 'AcceptContract') {
            $template = ModelsTemplate::where('Type', 'acceptcontract')->first();
            Mail::send(new CancelContractRequest($this->contract->ContractId, $this->contract->ContractIdReference, $companyName, $template, $this->partner, $this->action));
        } else if($this->action == 'InactiveContract') {
            $template = ModelsTemplate::where('Type', 'cancelcontract')->first();
            Mail::send(new CancelContractRequest($this->contract->ContractId, $this->contract->ContractIdReference, $companyName, $template, $this->partner, $this->action));
        }
        if(isset($alert)){
            $alertData = Alert::with('source')->where('AlertId', $alert->AlertId)->selectRaw('UserId ,AlertId ,ClientId ,AlertSourceTypeId, EntityId AS EI ,IsRead ,Content , AlertType,Status,UpdatedAt,CreatedAt')->first()->toArray();
            ExportFiles::dispatch(CONTRACT_ALERT, [], auth('api')->user(), UPDATE, $this->partner, $alertData);
        }
    }
}
