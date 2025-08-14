<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Message\MessageLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GetMessageRecipientsV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var int
     */
    protected $parentId;

    /**
     * @var int
     */
    protected $isPublic;

    /**
     * @var object
     */
    protected $user;

    /**
     * @var int
     */
    protected $clientId;

    /**
     * @var array
     */
    protected $req;

    /**
     * @var bool
     */
    protected $updateStatus;

    /**
     * @var mixed
     */
    protected $messageDetails;

    /**
     * @var mixed
     */
    protected $partnerAndTeamMembers;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($parentId, $isPublic, $sender, $clientId, $req, $messageDetails, $partnerAndTeamMembers, $updateStatus = false)
    {
        $this->parentId = $parentId;
        $this->isPublic = $isPublic;
        $this->user = $sender;
        $this->clientId = $clientId;
        $this->req = $req;
        $this->updateStatus = $updateStatus;
        $this->messageDetails = $messageDetails;
        $this->partnerAndTeamMembers = $partnerAndTeamMembers;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $partnerAndTeamMembers = $this->partnerAndTeamMembers;
        if (!$this->updateStatus){
            $partnerAndTeamMembers = !$this->isPublic ? $this->req['To'] : array_unique(array_merge($this->req['To'], $partnerAndTeamMembers));
        }
        else {
            $messageRecipients = MessageLink::where('ClientMessageId', $this->messageDetails->ClientMessageId)->pluck('UserId')->toArray();
            $partnerAndTeamMembers = array_unique(array_merge($messageRecipients, $partnerAndTeamMembers, [$this->messageDetails->UserId]));
        }
        //emit socket event for all team members
        foreach ($partnerAndTeamMembers as $partnerAndTeamMember) {
            ExportFiles::dispatch(MESSAGE, (object)$this->req, $this->user, CREATE, $partnerAndTeamMember, $this->messageDetails);
        }
    }
}