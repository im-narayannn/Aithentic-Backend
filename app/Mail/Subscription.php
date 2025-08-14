<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class Subscription extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($emails, $planName, $type, $maxAssets)
    {
        $this->emails = $emails;
        $this->planName = $planName;
        $this->type = $type;
        $this->maxAssets = $maxAssets;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        if($this->type == 'Create') {
            $template = Template::where('Type', 'subscriptioncreate')->first();
        } else if ($this->type == COMMERCIAL_UPDATE) {
            $template = Template::where('Type', COMMERCIAL_UPDATE)->first();
        } else {
            $template = Template::where('Type', 'subscriptionupdate')->first();
        }
        return $this->view('mail.subscription', ['template' => $template->Message, 'planName' => $this->planName, 'maxAssets' => $this->maxAssets])
            ->from(config('mail.from.address'))
            ->to($this->emails)
            ->subject($template->Subject);
    }
}
