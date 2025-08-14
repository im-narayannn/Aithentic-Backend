<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SuspendAccountMail extends Mailable
{

    use Queueable,
        SerializesModels;

    /**
     * @var object
     */
    protected $endDate;
    protected $user;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($endDate, $user)
    {
        $this->endDate = $endDate;
        $this->user = $user;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $template = Template::where('Type', 'suspendAccount')->first();
        return $this->subject($template->Subject)
                        ->view('mail.suspendaccount', [
                            'body' => $template->Message,
                            'date' => $this->endDate,
                        ])
                        ->from(config('mail.from.address'))
                        ->to($this->user->Email);
    }
}
