<?php

namespace App\Mail;

use App\Models\Template;
use App\Models\User\UserInviteEmail;
use App\Models\User\UserRole;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MakePayment extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @var string
     */
    protected $email;

    /**
     * @var string
     */
    protected $role;

    /**
     * @var string
     */
    protected $type;

    /**
     * @var string
     */
    protected $amount;

    /**
     * @var string
     */
    protected $token;

    /**
     * @var object
     */
    protected $template;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($email, $role, $amount, $type, $token)
    {
        $this->email = $email;
        $this->role = $role;
        $this->type = $type;
        $this->token = $token;
        $this->amount = $amount;
        $this->template = Template::where('Type', $this->type)->first();
    }

    /**
     * Get the message envelope.
     *
     * @return \Illuminate\Mail\Mailables\Envelope
     */
    public function envelope()
    {
        return new Envelope(
            config('mail.from.address'),
            [$this->email],
            subject: $this->template->Subject,
        );
    }

    /**
     * Get the message content definition.
     *
     * @return \Illuminate\Mail\Mailables\Content
     */
    public function content()
    {
        $logo = getAithenticLogo();
        UserInviteEmail::create(['CompanyRoleId' => UserRole::ADMIN, 'Email' => $this->email, 'Token' => $this->token, 'MailType' => UserInviteEmail::PAYMENT]);
        return new Content(
            view: 'mail.payment',
            with: ['role' => $this->role, 'email' => $this->email, 'logo' => $logo, 'body' => $this->template->Message, 'token' => $this->token, 'type' => $this->type, 'amount' => $this->amount]
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array
     */
    public function attachments()
    {
        return [];
    }
}
