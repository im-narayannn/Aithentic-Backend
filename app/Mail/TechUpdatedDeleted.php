<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class TechUpdatedDeleted extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($userId, $updateOrDelete, $template, $assignedUser, $assetId, $user, $alternateEmail)
    {
        $this->userId = $userId;
        $this->updateOrDelete = $updateOrDelete;
        $this->user = $user;
        $this->assetId = $assetId;
        $this->template = $template;
        $this->alternateEmail = $alternateEmail;
        $this->assignedUser = $assignedUser;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $emails = array($this->user->Email);
        if($this->alternateEmail)
            array_push($emails, $this->alternateEmail);
        return $this->view('mail.techupdatedordeleted', ['updateOrDelete' => $this->updateOrDelete, 'user' => 'You', 'assetId' => $this->assetId, 'template' => $this->template->Message])
            ->from(config('mail.from.address'))
            ->to($emails)
            ->subject($this->template->Subject);
    }
}
