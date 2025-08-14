<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Template;

class InviteTeamMember extends Mailable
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
        $content = Template::where('Type', 'inviteteammember')->first();
        return $this->view('mail.invite_team_member', ['email' => $this->email, 'token' => $this->token, 'type' => 'TeamMember', 'body' => $content->Message])
            ->from(config('mail.from.address'))
            ->to($this->email)
            ->subject($content->Subject);
    }
}
