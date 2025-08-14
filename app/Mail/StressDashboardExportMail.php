<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Template;

class StressDashboardExportMail extends Mailable
{
    use Queueable, SerializesModels;

    public $email;
    public $url;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($url, $email)
    {
        //
        $this->email = $email;
        $this->url = $url;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $content = Template::where('Type', 'Export')->first();
        return $this->subject($content->Subject)
            ->to($this->email)
            ->from(config('mail.from.address'))
            ->view('mail.stress_dashboard_export_template', ['url' => $this->url, 'body' => $content->Message, 'logo' => getAithenticLogo()]);
    }
}