<?php

namespace App\Jobs\v7;

use App\Mail\SystemNotification;
use App\Models\Alerts\Alert;
use App\Models\Template;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class RestoreAccountJobV7 implements ShouldQueue
{

    use Dispatchable,
        InteractsWithQueue,
        Queueable,
        SerializesModels;

    /**
     * @var object
     */
    protected $user;

    /**
     * @var object
     */
    protected $clientId;

    /**
     * @var object
     */
    private $template;

    /**
     * @var object
     */
    public $templates;

    /**
     * @var string
     */

    private $alert = Alert::ACCOUNT_CONTRACT_REACTIVATED;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($user, $clientId)
    {
        $this->user = $user;
        $this->clientId = $clientId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $this->template = $this->getTemplateStatus(); //get templateStatus and data
        $this->templates = Template::where('Type', 'restore contract')->first();  //check for restore contract
        $emails = array($this->user->Email);
        Mail::send(new SystemNotification($emails, $this->templates)); // Alert Notification Template creation

        // insert new record in Alert
        $isAlertPerimssion = checkAlertsPermission($this->user->UserId, CONTRACT_ALERTS);
        if($isAlertPerimssion) {
            Alert::insert(['ClientId' => $this->clientId,
            'UserId' => $this->user->UserId,
            'AlertSourceTypeId' => $this->alert,
            'AlertType' => 'Response',
            'EntityId' => 0,
            'Content' => $this->template,
            'CreatedAt' => Carbon::now('UTC'),
            'UpdatedAt' => Carbon::now('UTC')]);
        }
    }

    /**
     * This method used to query the DB table AlertTemplate
     *
     * @return mixed
     */
    private function getTemplateStatus()
    {
        return DB::table('AlertTemplate')
            ->where('AlertSourceTypeId', Alert::ACCOUNT_CONTRACT_REACTIVATED)
            ->first()
            ->TemplateDesc;
    }
}
