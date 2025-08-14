<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Template;
use Illuminate\Mail\Mailables\Headers;

class RegisterMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @var array
     */
    protected $details;

    /**
     * @var string
     */
    protected $type;

    /**
     * @var string
     */
    protected $token;
    
    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($details, $token, $type = null)
    {
        $this->details = $details;
        $this->type = $type;
        $this->token = $token;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $token = $this->token;
        if ($this->type == 'Partner')
            $content = Template::where('Type', 'verifypartnermail')->first();
        else
            $content = Template::where('Type', 'verifymail')->first();
        return $this->subject($content->Subject)
            ->view('mail.verifymail', [
                    'body' => $content->Message, 
                    'email' => $this->details['Email'],
                    'token' => $token,
                    'contractId' => $this->type == 'Contract' ? $this->details['ContractId'] : null,
                    'type' => $this->type,
                    'roleName' => $this->details['RoleId'] == 1 ? 'an '.getRoleName($this->details['RoleId']) : 'a '.getRoleName($this->details['RoleId']),
                    'logo' => getAithenticLogo()
                ])
            ->from(config('mail.from.address'))
            ->to($this->details['Email']);
    }

    public function headers()
    {
        return new Headers(
            text: [
                'List-Unsubscribe' => '<mailto:no-replay@aithentic.com?subject=unsubscribe>'
            ]
        );
    }
}
