<?php

namespace App\Console\Commands;

use App\Models\Alerts\Alert;
use App\Models\Clients\ClientAlertConfig;
use DateTime;
use DateTimeZone;
use Illuminate\Console\Command;

class DeleteNotification extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'delete:notification';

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
        $alertSetting = ClientAlertConfig::pluck('ClientId', 'DaysChangeNotification')->toArray();
        foreach($alertSetting as $daysChange => $clientId) {
            $alerts = Alert::where('ClientId', $clientId)->get();
            foreach($alerts as $alert) {
                $datetime1 = new DateTime($alert->CreatedAt);
                $datetime2 = new DateTime('now', (new DateTimeZone('UTC')));
                $interval = $datetime1->diff($datetime2);
                $days = $interval->format('%a');
                if($days >= $daysChange) {
                    Alert::where('AlertId', $alert->AlertId)->update(['Status' => 'Deleted']);
                }
            }
        }
    }
}
