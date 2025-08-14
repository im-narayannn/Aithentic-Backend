<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use App\Models\Alerts\Alert;
use App\Models\User\UserClientLink;
use App\Models\Company\Company;

class SuspendReactivateContract extends Command
{
  /**
   * The name and signature of the console command.
   *
   * @var string
   */
  protected $signature = 'suspendReativateContract';

  /**
   * The console command description.
   *
   * @var string
   */
  protected $description = 'Command description';

  /**
   * Create a new command instance.
   *
   * @return void
   */
  public function __construct()
  {
    parent::__construct();
  }

  /**
   * Execute the console command.
   *
   * @return int
   */
  public function handle()
  {
    Log::info("Suspend/Reativate Contract");
    $suspendContracts = DB::table('ContractSuspend')->whereDate('StartDate', Carbon::now('UTC')->startOfDay())->pluck('ContractId')->toArray();


    $suspendContract = DB::table('Contract')->where('ContractId', $suspendContracts)->get();

    DB::table('Alert')->whereIn('EntityId', $suspendContracts)->whereIn('AlertSourceTypeId', [Alert::CONTRACT_ACCEPT, Alert::CONTRACT_REACTIVATE])->update(['Status' => 'Deleted']);

    $template = DB::table('AlertTemplate')->where('AlertTemplateId', Alert::CONTRACT_SUSPENDED)->first()->TemplateDesc;


    foreach ($suspendContract as $contract) {
      if (!Alert::where('EntityId', $contract->ContractId)->where('status', '<>', 'Deleted')->exists()) {
        $users = UserClientLink::where('ClientId', $contract->ClientIdFrom)->pluck('UserId')->toArray();
        $company = Company::where('CompanyId', $contract->CompanyIdFrom)->first()->CompanyName;

        $dataTo = [];
        foreach ($users as $user) {
          array_push($dataTo, [
            'ClientId' => $contract->ClientIdFrom,
            'UserId' => $user,
            'AlertSourceTypeId' => Alert::CONTRACT_SUSPENDED,
            'AlertType' => 'Response',
            'EntityId' => $contract->ContractId,
            'Content' => str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $company], $template),
            'CreatedAt' =>  Carbon::now('UTC'),
            'UpdatedAt' => Carbon::now('UTC'),
          ]);
        }
        Redis::set('updateTechChart: ' . $contract->ClientIdFrom, null);

        $usersTo = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                      ->where('u.UserStatus', ACTIVE)
                      ->where('ClientId', $contract->ClientIdTo)
                      ->pluck('u.UserId')->toArray();
        $companyTo = Company::where('CompanyId', $contract->CompanyIdTo)->first()->CompanyName;

        foreach ($usersTo as $userTo) {
            $isAlertPerimssion = checkAlertsPermission($userTo, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                array_push($dataTo, [
                    'ClientId' => $contract->ClientIdTo,
                    'UserId' => $userTo,
                    'AlertSourceTypeId' => Alert::CONTRACT_SUSPENDED,
                    'AlertType' => 'Response',
                    'EntityId' => $contract->ContractId,
                    'Content' => str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $companyTo], $template),
                    'CreatedAt' =>  Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC'),
                ]);
            }
        };
        Redis::set('updateTechChart: ' . $contract->ClientIdTo, null);
        /*Insert data in Alert table*/
        Alert::insert($dataTo);
      }
    }


    $statusId = DB::table('ContractStatus')->where('ContractStatusName', 'Suspend')->first()->ContractStatusId;
    DB::table('Contract')->whereIn('ContractId', $suspendContracts)->update(['ContractStatusId' => $statusId]);

    $reactivateContracts = DB::table('ContractSuspend')->whereDate('EndDate', Carbon::now('UTC')->startOfDay())->pluck('ContractId')->toArray();

    $reactivateContract = DB::table('Contract')->where('ContractId', $reactivateContracts)->get();

    DB::table('Alert')->whereIn('EntityId', $reactivateContracts)->whereIn('AlertSourceTypeId', [Alert::CONTRACT_SUSPENDED])->update(['Status' => 'Deleted']);

    $template = DB::table('AlertTemplate')->where('AlertTemplateId', Alert::CONTRACT_REACTIVATE)->first()->TemplateDesc;

    foreach ($reactivateContract as $contract) {
      if (!Alert::where('EntityId', $contract->ContractId)->where('status', '<>', 'Deleted')->exists()) {
        $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                      ->where('u.UserStatus', ACTIVE)
                      ->where('ClientId', $contract->ClientIdFrom)
                      ->pluck('u.UserId')->toArray();
        $company = Company::where('CompanyId', $contract->CompanyIdFrom)->first()->CompanyName;

        $dataTo = [];
        foreach ($users as $user) {
            $isAlertPerimssion = checkAlertsPermission($user, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                array_push($dataTo, [
                    'ClientId' => $contract->ClientIdFrom,
                    'UserId' => $user,
                    'AlertSourceTypeId' => Alert::CONTRACT_REACTIVATE,
                    'AlertType' => 'Response',
                    'EntityId' => $contract->ContractId,
                    'Content' => str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $company], $template),
                    'CreatedAt' =>  Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC'),
                ]);
            }
        }
        Redis::set('updateTechChart: ' . $contract->ClientIdFrom, null);

        $usersTo = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                    ->where('u.UserStatus', ACTIVE)
                    ->where('ClientId', $contract->ClientIdTo)
                    ->pluck('u.UserId')->toArray();
        $companyTo = Company::where('CompanyId', $contract->CompanyIdTo)->first()->CompanyName;

        foreach ($usersTo as $userTo) {
            $isAlertPerimssion = checkAlertsPermission($userTo, CONTRACT_ALERTS);
            if($isAlertPerimssion) {
                array_push($dataTo, [
                    'ClientId' => $contract->ClientIdTo,
                    'UserId' => $userTo,
                    'AlertSourceTypeId' => Alert::CONTRACT_REACTIVATE,
                    'AlertType' => 'Response',
                    'EntityId' => $contract->ContractId,
                    'Content' => str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $companyTo], $template),
                    'CreatedAt' =>  Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC'),
                ]);
            }
        };
        Redis::set('updateTechChart: ' . $contract->ClientIdTo, null);
        /*Insert data in Alert table*/
        Alert::insert($dataTo);
      }
    }

    $statusId = DB::table('ContractStatus')->where('ContractStatusName', 'Reactivate')->first()->ContractStatusId;
    DB::table('Contract')->whereIn('ContractId', $reactivateContracts)->update(['ContractStatusId' => $statusId]);

    $clients = DB::table('Contract')->whereIn('ContractId', array_merge($suspendContracts, $reactivateContracts))
      ->pluck('ClientIdFrom', 'ClientIdTo')->toArray();
    foreach ($clients as $to => $from) {
      if ($to)
        Redis::set('updateTechChart: ' . $to, "");
      if ($from)
        Redis::set('updateTechChart: ' . $from, "");
    }
    Log::info(Carbon::now('UTC'));
  }
}
