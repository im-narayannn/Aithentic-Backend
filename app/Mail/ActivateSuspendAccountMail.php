<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ActivateSuspendAccountMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($enddate, $userId, $email, $logo = null)
    {
        $this->enddate = $enddate;
        $this->userId = $userId;
        $this->email = $email;
        $this->logo = $logo;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $content = Template::where('Type', 'SuspendActivation')->first();
        return $this->view('mail.activate_suspend_account', ['template' => $content->Message, 'enddate' => $this->enddate, 'logo' => $this->logo])
            ->from(config('mail.from.address'))
            ->to($this->email)
            ->subject($content->Subject);

    }
}
