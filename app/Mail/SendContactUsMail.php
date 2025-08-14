<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SendContactUsMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($email, $req, $token)
    {
        $this->email = $email;
        $this->req = $req;
        $this->token = $token;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $content = Template::where('Type', 'contactUs')->first();
        return $this->view('mail.contactUsMail', ['email' => $this->email, 'token' => $this->token, 'body' => $content->Message, 'name' => $this->req->Firstname.' '.$this->req->LastName, 'companyName' => $this->req->CompanyName, 'roleName' => getRoleName($this->req->RoleId), 'email' => $this->req->Email, 'problem' => $this->req->Problem == ALL_OF_THE_ABOVE ? BUSINESS_PROBLEMS : $this->req->Problem, 'details' => $this->req->DetailInfo])
            ->from(config('mail.from.address'))
            ->to($this->email)
            ->subject($content->Subject);
    }
}
