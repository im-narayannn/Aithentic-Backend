<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Template;

class ForgotPassword extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($email, $token)
    {
        $this->email = $email;
        $this->token = $token;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $content = Template::where('Type', 'userresetpassword')->first();
        return $this->view('forgetpassword.verify', ['email' => $this->email, 'token' => $this->token, 'body' => $content->Message, 'logo' => getAithenticLogo()])
            ->from(config('mail.from.address'))
            ->to($this->email)
            ->subject($content->Subject);
    }
}
