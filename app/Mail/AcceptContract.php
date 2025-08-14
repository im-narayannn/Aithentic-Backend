<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AcceptContract extends Mailable
{
    use Queueable, SerializesModels;

    protected $token;
    protected $email;
    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($email, $token, $contractId)
    {
        $this->token = $token;
        $this->email = $email;
        $this->contractId = $contractId;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $content = Template::where('Type', 'contract')->first();
        return $this->view('mail.accept_contract', ['CompanyName' => auth('api')->user()->userClientLink->userCompany->CompanyName, 'email' => $this->email, 'token' => $this->token, 'body' => $content->Message, 'contractId' => $this->contractId])
            ->from(config('mail.from.address'))
            ->to($this->email)
            ->subject($content->Subject);
    }
}
