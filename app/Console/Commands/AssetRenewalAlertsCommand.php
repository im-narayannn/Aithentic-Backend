<?php

namespace App\Console\Commands;

use App\Models\Alerts\Alert;
use App\Models\Alerts\Template;
use Illuminate\Console\Command;
use App\Models\Technology\TechCost;

class AssetRenewalAlertsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'asset:renewal';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'This command is used to insert alerts into Alerts table
    for asset renewals notifications.';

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
        $data = [];
        $alerts = $this->getAlertsData();
        $alertTemplate = $this->getAlertTemplate();

        foreach ($alerts as $alert) {
            if (isset($alert->clientAlertConfig) &&
                ($alert->RenewalDate >= now() &&
                 $alert->RenewalDate <= now()->addDays($alert->clientAlertConfig->DaysContractEnd))) {
                $isAlertPerimssion = checkAlertsPermission($alert->userClientLink->UserId, SYSTEM_ALERTS);
                if ($isAlertPerimssion) {
                    array_push($data, [
                        'ClientId' => $alert->ClientId,
                        'UserId' => $alert->userClientLink->UserId,
                        'AlertSourceTypeId' => Alert::ALERT_SOURCE_TYPE_RENEWAL,
                        'AlertType' => 'System',
                        'EntityId' => $alert->techCostItemTechLink->itemTech->ItemTechId,
                        'Content' => str_replace(
                            ['<Day>', '<AssetId>'],
                            [
                                now()->diffInDays($alert->RenewalDate),
                                $alert->techCostItemTechLink->itemTech->AssetId
                            ],
                            $alertTemplate->TemplateDesc
                        ),
                        'Status' => Alert::ACTIVE,
                        'CreatedAt' => now(),
                        'UpdatedAt' => now()
                    ]);
                    
                }
            }
        }

        Alert::insert($data);
    }

    /**
     * get renewal date alert template
     * @return collection
     */
    public function getAlertTemplate()
    {
        return Template::where('alertSourceTypeId', Alert::ALERT_SOURCE_TYPE_RENEWAL)->first();
    }

    /**
     * get Alerts data from TechCost table
     * @return collection
     */
    public function getAlertsData()
    {
        return  TechCost::with(['techCostItemTechLink' => function ($query) {
            $query->select('TechCostItemTechLinkId', 'ClientId', 'ItemTechId', 'TechCostId', 'Status');
        },
        'techCostItemTechLink.itemTech' => function($query) {
            $query->select('ItemTechId', 'ClientId', 'AssetId', 'ItemTechStatus');
        },
        'clientAlertConfig' => function($query) {
            $query->select('ClientAlertConfigId', 'ClientId', 'DaysContractEnd');
        },
        'userClientLink'])
        ->where('RenewalDate', '>=', now())
        ->select('TechCostId', 'ClientId', 'RenewalDate', 'Status')
        ->get();
    }
}
