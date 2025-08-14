<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Template;

class CreditCardExpireSoon extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($emails,$card,$month)
    {
        $this->email = $emails;
        $this->card =  $card;
        $this->month = $month;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        if($this->month == 2){
           $content = Template::where('Type', 'OneMonth')->first();
        }else{
           $content = Template::where('Type', 'TwoMonth')->first();
        }
        
        $card = 'XXXX'.$this->card;
        return $this->view('mail.card_expire_soon', ['card' => $card, 
             'body' => $content->Message])
            ->from(config('mail.from.address'))
            ->to($this->email)
            ->subject($content->Subject);
    }
}
