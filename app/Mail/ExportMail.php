<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\User\User;
use App\Models\Template;

class ExportMail extends Mailable
{
    use Queueable, SerializesModels;

    protected $userId;
    protected $url;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($userId, $url)
    {
        $this->userId = $userId;
        $this->url = $url;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $email = User::find($this->userId)->Email;
        $content = Template::where('Type', 'Export')->first();
        return $this->view('mail.export', ['email' => $email, 'awsurl' => $this->url, 'body' => $content->Message])
            ->from(config('mail.from.address'))
            ->to($email)
            ->subject($content->Subject);
    }
}
