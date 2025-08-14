<?php

namespace App\Jobs\v7;

use App\Mail\TechUpdatedDeleted as MailTechUpdatedDeleted;
use App\Models\Clients\ClientAlertConfig;
use App\Models\Technology\ItemTech;
use App\Models\Template;
use App\Models\User\User;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class TechUpdatedDeletedV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $updateOrDelete;
    protected $userId;
    protected $itemTechId;
    protected $clientId;
    protected $assignedClientId;
    protected $assignedUserId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($updateOrDelete, $itemTechId, $assignedUserId, $clientId, $assignedClientId, $userId)
    {
        $this->updateOrDelete = $updateOrDelete;
        $this->userId = $userId;
        $this->itemTechId = $itemTechId;
        $this->clientId = $clientId;
        $this->assignedClientId = $assignedClientId;
        $this->assignedUserId = $assignedUserId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $assetId = ItemTech::find($this->itemTechId)->AssetId;
        $assignedUser = User::find($this->assignedUserId);
        $user = User::find($this->userId);
        if($this->updateOrDelete == 'Deleted') {
            $template = Template::where('Type', 'techdelete')->first();
        } else if($this->updateOrDelete == 'Updated') {
            $template = Template::where('Type', 'techupdate')->first();
        } else {
            $template = Template::where('Type', 'techcreate')->first();
        }

        $alertSettings = ClientAlertConfig::where('ClientId', $this->clientId)->first();
        Mail::send(new MailTechUpdatedDeleted($this->userId, $this->updateOrDelete, $template, $assignedUser, $assetId, $user, $alertSettings && $alertSettings->EmailBusiness && $alertSettings->EmailAlert ? $alertSettings->EmailBusiness : null));
    }

    public function failed(Exception $e) {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
