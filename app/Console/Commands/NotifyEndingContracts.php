<?php

namespace App\Console\Commands;

use App\Models\Alerts\Alert;
use App\Models\Clients\ClientAlertConfig;
use App\Models\Company\Company;
use App\Models\Contract\Contract;
use App\Models\User\UserClientLink;
use DateTime;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NotifyEndingContracts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notify:endingcontracts';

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
     * find all clients settings and their team members, insert each user data in alert table.
     *
     * @return void
     */
    public function handle()
    {
        //select client data
        $clients = ClientAlertConfig::pluck('ClientId', 'DaysContractEnd')->toArray();
        foreach($clients as $daysContractEnd => $clientId) {
            //select partners and end date of each contract
            $contracts = Contract::where('ClientIdFrom', $clientId)
                    ->select('ContractId', 'EndDate', 'ClientIdTo', 'ContractIdReference', 'CompanyIdTo', 'CompanyIdFrom')->get();
            foreach($contracts as $contract) {
                $datetime1 = new DateTime($contract->EndDate);
                $datetime2 = new DateTime('now', (new DateTimeZone('UTC')));
                //find diff in current date and contract end date
                $interval = $datetime1->diff($datetime2);
                $days = $interval->format('%a');
                // check if days are ltoe to contract notification setting days
                if($days <= $daysContractEnd) {
                    // find all users and their team members + partners and team members
                    $users = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
                    $partnerUsers = UserClientLink::where('ClientId', $contract->ClientIdTo)->pluck('UserId')->toArray();
                    $template = DB::table('AlertTemplate')->where('AlertTemplateId', Alert::CONTRACT_ABOUT_END)->first()->TemplateDesc;
                    foreach($users as $userId) {
                        $company = Company::find($contract->CompanyIdTo)->CompanyName;
                        $template = str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $company], $template);
                        Alert::firstOrCreate(['UserId' => $userId, 'AlertSourceTypeId' => Alert::CONTRACT_ABOUT_END, 'EntityId' => $contract->ContractId], ['ClientId' => $clientId, 'IsRead' => 0, 'Content' => $template, 'AlertType' => 'Response']);
                    }
                    foreach($partnerUsers as $userId) {
                        $company = Company::find($contract->CompanyIdFrom)->CompanyName;
                        $template = str_replace(['<Id>', '<Company>'], [$contract->ContractIdReference, $company], $template);
                        Alert::firstOrCreate(['UserId' => $userId, 'AlertSourceTypeId' => Alert::CONTRACT_ABOUT_END, 'EntityId' => $contract->ContractId], ['ClientId' => $contract->ClientIdTo, 'IsRead' => 0, 'Content' => $template, 'AlertType' => 'Response']);
                    }
                }
            }
        }
    }
}
