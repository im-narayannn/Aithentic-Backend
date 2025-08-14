<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class UnreadAlertsEmail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @var string
     */
    protected $email;

    /**
     * @var mixed
     */
    protected $data;

    /**
     * @var mixed
     */
    protected $fullName;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($email, $data, $fullName)
    {
        $this->email = $email;
        $this->data = $data;
        $this->fullName = $fullName;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        // Disabled email sending:
        // $content = Template::where('Type', 'unreadAlertsEmail')->first();
        // return $this->view('mail.unread_alerts_email', ['template' => $content->Message, 'data' => $this->data, 'fullName' => $this->fullName])
        //     ->from(config('mail.from.address'))
        //     ->to($this->email)
        //     ->subject($content->Subject);
        return $this;
    }
}
