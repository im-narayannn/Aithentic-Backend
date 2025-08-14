<?php

namespace App\Console\Commands;

use App\Models\Alerts\Alert;
use App\Models\Clients\ClientAlertConfig;
use App\Models\User\User;
use DateTime;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Mail\AuditWarning as AuditWarningMail;
use App\Models\Technology\BrandProductMaster;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;

class AuditWarning extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'audit:warning';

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
     * get audit date from config table, insert in alert table audit days before.
     * find no of days b/w auditdate(setting date audit) and today
     * check diff b/w 'DaysAlertAuditInterval' and above no of days
     * if we are 'DaysAlertAuditWarning' or less days away then update alert and send email
     *
     * @return void
     */
    public function handle()
    {
        try {
            $alertSetting = ClientAlertConfig::select('ClientId', 'DaysAlertAuditInterval', 'DaysAlertAuditWarning', 'AuditDate', 'DaysContractEnd')->get();
            //$template = DB::table('AlertTemplate')->where('AlertTemplateId', Alert::ITEM_AUDIT)->first()->TemplateDesc;
            //\Log::info($alertSetting);
            foreach ($alertSetting as $setting) {
                $datetime1 = new DateTime($setting->AuditDate);
                $datetime2 = new DateTime('now', (new DateTimeZone('UTC')));
                $interval = $datetime1->diff($datetime2);
                $days = $interval->format('%a');

                $daysDiff = $setting->DaysAlertAuditInterval - $days;
                //$daysEOL = $setting->DaysContractEnd - $days;

                //send asset related notification only to assignned member
                //\Log::info($setting->ClientId);
                $items = ItemTech::where('ClientId', $setting->ClientId)->select('ItemAssignedId', 'ItemTechId', 'AssetId', 'BrandProductId')->get();
                //$template = str_replace('<day>', $setting->DaysAlertAuditWarning, $template);
                //\Log::info($daysDiff);
                //send email to alertnate business email

                foreach ($items as $item) {
                    if ($setting->EmailBusiness && $setting->EmailAlert && $daysDiff <= $setting->DaysAlertAuditWarning && $daysDiff > 0) {
                        Mail::send(new AuditWarningMail($setting->EmailBusiness, $daysDiff, $item->AssetId));
                    }
                    //\Log::info($item);
                    $user = ItemAssigned::where('ItemAssignedId', $item->ItemAssignedId)->first()->UserId;
                    $eol = new DateTime(BrandProductMaster::find($item->BrandProductId)->EndOfLife);
                    $eol = $eol->diff((new DateTime('now', (new DateTimeZone('UTC')))))->format('%a');
                    // \Log::info($user);
                    if($user) {
                        // \Log::info($user);
                        //audit warning
                        $alert = DB::table('AlertTemplate')->where(['AlertSourceTypeId' => Alert::ITEM_AUDIT])->first();
                        $alert = str_replace(['<Day>', '<AssetId>'], [$daysDiff, $item->AssetId], $alert->TemplateDesc);
                        if ($daysDiff <= $setting->DaysAlertAuditWarning && $daysDiff > 0) {
                            if ($user) {
                                $email = User::find($user)->Email;
                            }
                            Mail::send(new AuditWarningMail($email, $daysDiff, $item->AssetId));
                            $isAlertPerimssion = checkAlertsPermission($user, SYSTEM_ALERTS);
                            if($isAlertPerimssion) {
                                Alert::create(['UserId' => $user, 'ClientId' => $setting->ClientId, 'AlertSourceTypeId' => Alert::ITEM_AUDIT, 'EntityId' => $item->ItemTechId, 'Content' => $alert, 'AlertType' => 'System']);
                            }
                        }

                        //end of life warning
                        $alert = DB::table('AlertTemplate')->where(['AlertSourceTypeId' => Alert::EOL])->first();
                        $alert = str_replace(['<Day>', '<AssetId>'], [$eol, $item->AssetId], $alert->TemplateDesc);
                        //\Log::info($eol);
                        if ($eol <= $setting->DaysContractEnd && $eol > 0) {
                            //\Log::info($setting->DaysContractEnd);
                            if ($user) {
                                $email = User::find($user)->Email;
                            }
                            //Mail::send(new AuditWarningMail($email, $setting->DaysAlertAuditWarning));
                            $isAlertPerimssion = checkAlertsPermission($user, SYSTEM_ALERTS);
                            if($isAlertPerimssion) {
                                Alert::create(['UserId' => $user, 'ClientId' => $setting->ClientId, 'AlertSourceTypeId' => Alert::EOL, 'EntityId' => $item->ItemTechId, 'Content' => $alert, 'AlertType' => 'System']);
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            \Log::info($e->getMessage());
        }
    }
}
