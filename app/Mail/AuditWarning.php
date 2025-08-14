<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Template;

class AuditWarning extends Mailable
{
    use Queueable, SerializesModels;
    
    protected $email;
    protected $days;
    protected $assetId;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($email, $days, $assetId)
    {
        $this->email = $email;
        $this->days = $days;
        $this->assetId = $assetId;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
       // Disabled email sending:
       // $content = Template::where('Type', 'Auditwarning')->first();
       // return $this->view('mail.audit_warning', ['days' => $this->days, 'body' => $content->Message, 'assetId' => $this->assetId])
       //     ->from(config('mail.from.address'))
       //     ->to($this->email)
       //     ->subject($content->Subject);
       return $this;
    }
}
