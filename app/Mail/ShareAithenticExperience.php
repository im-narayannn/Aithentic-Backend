<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class ShareAithenticExperience extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @var string
     */
    protected $senderName;

    /**
     * @var string
     */
    protected $receiverEmail;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($senderName, $receiverEmail)
    {
        $this->receiverEmail = $receiverEmail;
        $this->senderName = $senderName;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        try {
            $template = Template::where('Type', 'aithenticExperience')->first();
            $logo = getAithenticLogo();
            
            $returnValue =  $this->subject($template->Subject)
                ->view('mail.aithentic_experience', [
                    'body' => $template->Message,
                    'name' => $this->senderName,
                    'logo' => $logo
                ])
                ->from(config('mail.from.address'))
                ->to($this->receiverEmail);
                getHelperFunctions()->logEmailSent('aithenticExperience', [$this->receiverEmail]);
                return $returnValue;
                
        } catch (\Exception $e) {
            getHelperFunctions()->logEmailSent('aithenticExperience', [$this->receiverEmail],$e);
            throw new \Exception($e->getMessage());
        }
    }
}
