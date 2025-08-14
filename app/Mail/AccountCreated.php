<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Template;

class AccountCreated extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @var mixed
     */
    protected $emails;

    /**
     * @var mixed
     */
    protected $roleName;

    /**
     * @var mixed
     */
    protected $mailTemplate;
    
    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($emails, $mailTemplate, $roleName = null)
    {
        $this->emails = $emails;
        $this->roleName = $roleName;
        $this->mailTemplate = $mailTemplate;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->subject($this->mailTemplate->Subject)
            ->view('mail.account_created', [
                    'template' => $this->mailTemplate->Message, 
                    'userRole' => $this->roleName == 1 ? 'an '.getRoleName($this->roleName) : 'a '.getRoleName($this->roleName)
                ])
            ->from(config('mail.from.address'))
            ->to($this->emails);
    }
}
