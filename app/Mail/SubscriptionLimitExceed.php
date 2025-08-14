<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

use function PHPSTORM_META\type;

class SubscriptionLimitExceed extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($userEmail, $logo ,$clip)
    {
        $this->email = $userEmail;
        $this->logo = $logo;
        $this->clip = $clip;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $emailTo = $this->email;
        if ($emailTo) {
                $emailFrom = config('mail.from.address');
                $content = Template::where('Type', 'SubscrtiptonLimitExceed')->first();
                return $this->view('mail.subscription_limit_exceed', ['emailFrom' => $emailFrom, 'email' => $emailTo, 'template' => $content->Message, 'Clip' =>$this->clip,  'logo' => $this->logo, 'subject' => $content->Subject])
                    ->from(config('mail.from.address'))
                    ->to($emailTo)
                    ->subject($content->Subject);
        }
    }
}
