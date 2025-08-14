<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SystemNotification extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($emails, $mailTemplate, $startDate = null, $endDate = null, $logo = null)
    {   
        
        $this->emails = $emails;
        $this->mailTemplate = $mailTemplate;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->logo = $logo;
        
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->view('mail.system_alert', ['template' => $this->mailTemplate->Message, 'startDate' => $this->startDate , 'endDate' => $this->endDate])
            ->from(config('mail.from.address'))
             ->to($this->emails)
            ->subject($this->mailTemplate->Subject);
    }
}
