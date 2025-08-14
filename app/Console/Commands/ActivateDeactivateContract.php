<?php

namespace App\Console\Commands;

use App\Jobs\v8\ContractCancelJob;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use App\Models\Alerts\Alert;
use App\Models\User\UserClientLink;
use App\Models\Company\Company;
use App\Models\Contract\Contract;
use App\Models\User\User;

class ActivateDeactivateContract extends Command
{
  /**
   * The name and signature of the console command.
   *
   * @var string
   */
  protected $signature = 'activateDeactivateContract';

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
    Log::info("Activate/Deativate Contract");
    $activeContract = DB::table('Contract')->where('ContractStatusId', Contract::ACCEPTED)->whereDate('StartDate', '<=', Carbon::now('UTC')->startOfDay())->get();
    $activeContracts = $activeContract->pluck('ContractId')->all();
    DB::table('Alert')->whereIn('EntityId', $activeContracts)->where('AlertSourceTypeId', Alert::CONTRACT_ACCEPT)->update(['Status' => 'Deleted', 'IsRead' => 1]);
    $template = DB::table('AlertTemplate')->where('AlertTemplateId', Alert::CONTRACT_ACTIVE)->first()->TemplateDesc;
    foreach ($activeContract as $contract) {
      $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                  ->where('u.UserStatus', ACTIVE)
                  ->where('ClientId', $contract->ClientIdFrom)
                  ->pluck('u.UserId')->toArray();
      $companyTo = Company::where('CompanyId', $contract->CompanyIdTo)->first()->CompanyName;
      $dataTo = [];
      foreach ($users as $user) {
        $isAlertPerimssion = checkAlertsPermission($user, CONTRACT_ALERTS);
        if($isAlertPerimssion) {
            array_push($dataTo, [
            'ClientId' => $contract->ClientIdFrom,
            'UserId' => $user,
            'AlertSourceTypeId' => Alert::CONTRACT_ACTIVE,
            'AlertType' => 'Response',
            'EntityId' => $contract->ContractId,
            'Content' => str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $companyTo], $template),
            'CreatedAt' =>  Carbon::now('UTC'),
            'UpdatedAt' => Carbon::now('UTC'),
            ]);
        }
        ContractCancelJob::dispatch($user, $contract->ClientIdFrom, $contract->CreatedBy, $contract, $contract->CompanyIdTo, 'InactiveContract');
      }
      Redis::set('updateTechChart: ' . $contract->ClientIdFrom, null);

      $usersTo = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                  ->where('u.UserStatus', ACTIVE)
                  ->where('ClientId', $contract->ClientIdTo)
                  ->pluck('u.UserId')->toArray();
      $companyFrom = Company::where('CompanyId', $contract->CompanyIdFrom)->first()->CompanyName;
      foreach ($usersTo as $userTo) {
        $isAlertPerimssion = checkAlertsPermission($userTo, CONTRACT_ALERTS);
        if($isAlertPerimssion) {
            array_push($dataTo, [
            'ClientId' => $contract->ClientIdTo,
            'UserId' => $userTo,
            'AlertSourceTypeId' => Alert::CONTRACT_ACTIVE,
            'AlertType' => 'Response',
            'EntityId' => $contract->ContractId,
            'Content' => str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $companyFrom], $template),
            'CreatedAt' =>  Carbon::now('UTC'),
            'UpdatedAt' => Carbon::now('UTC'),
            ]);
        }
        ContractCancelJob::dispatch($userTo, $contract->ClientIdTo, $contract->CreatedBy, $contract, $contract->CompanyIdFrom, 'InactiveContract');
      };

      Redis::set('updateTechChart: ' . $contract->ClientIdTo, null);
      /*Insert data in Alert table*/
      Alert::insert($dataTo);
    };

    $statusId = DB::table('ContractStatus')->where('ContractStatusName', 'Active')->first()->ContractStatusId;

    DB::table('Contract')->whereIn('ContractId', $activeContracts)->update(['ContractStatusId' => $statusId]);

    $inactiveContract = DB::table('Contract')->whereDate('EndDate', '<=', Carbon::now('UTC')->startOfDay())->where('ContractStatusId', '<>', Contract::INACTIVE)->get();
    $inactiveContracts = $inactiveContract->pluck('ContractId')->all();
    DB::table('Alert')->whereIn('EntityId', $activeContracts)->whereIn('AlertSourceTypeId', [Alert::CONTRACT_ACTIVE, Alert::CONTRACT_REACTIVATE])->update(['Status' => 'Deleted', 'IsRead' => 1]);

    $template = DB::table('AlertTemplate')->where('AlertTemplateId', Alert::CONTRACT_END)->first()->TemplateDesc;

    foreach ($inactiveContract as $contract) {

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
            'AlertSourceTypeId' => Alert::CONTRACT_END,
            'AlertType' => 'Response',
            'EntityId' => $contract->ContractId,
            'Content' => str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $company], $template),
            'CreatedAt' =>  Carbon::now('UTC'),
            'UpdatedAt' => Carbon::now('UTC'),
            ]);
        }
      }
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
            'AlertSourceTypeId' => Alert::CONTRACT_END,
            'AlertType' => 'Response',
            'EntityId' => $contract->ContractId,
            'Content' => str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $companyTo], $template),
            'CreatedAt' =>  Carbon::now('UTC'),
            'UpdatedAt' => Carbon::now('UTC'),
            ]);
        }
      };
      /*Insert data in Alert table*/
      Alert::insert($dataTo);
    };

    $statusId = DB::table('ContractStatus')->where('ContractStatusName', 'Inactive')->first()->ContractStatusId;

    DB::table('Contract')->whereIn('ContractId', $inactiveContracts)->update(['ContractStatusId' => $statusId]);

    $clients = DB::table('Contract')->whereIn('ContractId', array_merge($activeContracts, $inactiveContracts))
      ->pluck('ClientIdFrom', 'ClientIdTo')->toArray();
    foreach ($clients as $to => $from) {
      if ($to) {
        Redis::set('updateTechChart: ' . $to, "");
      }
      if ($from) {
        Redis::set('updateTechChart: ' . $from, "");
      }
    }
    Log::info(Carbon::now('UTC'));
  }
}
