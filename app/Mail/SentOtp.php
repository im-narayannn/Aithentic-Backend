<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Template;

class SentOtp extends Mailable
{
    use Queueable, SerializesModels;

    public $email;
    public $otp;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($otp, $email, $changePassword)
    {
        //
        $this->email = $email;
        $this->otp = $otp;
        $this->changePassword = $changePassword;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        if (is_null($this->changePassword)) {
            $content = Template::where('Type', 'otp')->first();
        } else {
            $content = Template::where('Type', 'changepasswordotp')->first();
        }
        $email = $this->email;
        $otp = $this->otp;
        return $this->subject($content->Subject)
            ->to($this->email)
            ->from(config('mail.from.address'))
            ->view('mail.otp', ['otp' => $otp, 'body' => $content->Message, 'logo' => getAithenticLogo()]);
    }
}
