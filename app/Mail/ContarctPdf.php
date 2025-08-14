<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ContarctPdf extends Mailable
{
    use Queueable, SerializesModels;

    // protected $name;
    /**
     * @var array
     */
    protected $emails = [];
    protected $pdf;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($emails, $pdf)
    {
        // $this->name = $name;
        $this->emails = $emails;
        $this->pdf = $pdf;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $content = Template::where('Type', 'pdf')->first();
        return $this->view('mail.pdf', ['body' => $content->Message])
            ->from(config('mail.from.address'))
            ->to($this->emails[0])
            ->cc(array_slice($this->emails, 1))
            ->subject($content->Subject)
            ->attach($this->pdf, [
                'as' => 'contract.pdf',
                'mime' => 'application/pdf',
           ]);
    }
}
