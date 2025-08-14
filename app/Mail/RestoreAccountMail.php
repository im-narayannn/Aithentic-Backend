<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class RestoreAccountMail extends Mailable
{

    use Queueable,
        SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($user)
    {
        $this->user = $user;
    }

    /**
     * Build the message.
     *
     * @return
     */
    public function build()
    {
        $template = Template::where('Type', 'restoreAccount')->first();
        return $this->subject($template->Subject)
            ->view('mail.suspendaccount', [
                'body' => $template->Message,
                'name' => $this->user->FirstName . ' ' . $this->user->LastName,
            ])
            ->from(config('mail.from.address'))
            ->to($this->user->Email);
    }
}
