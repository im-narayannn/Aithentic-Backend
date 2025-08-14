<?php

namespace App\Mail;

use App\Models\Template;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ClientExists extends Mailable
{
    use Queueable, SerializesModels;

    protected $firstName;
    protected $lastName;
    protected $email;
    protected $phone;
    protected $receivers;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($receivers, $firstName, $lastName, $email, $phone)
    {
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->phone = $phone;
        $this->email = $email;
        $this->receivers = $receivers;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        try {
            $content = Template::where('Type', 'clientexists')->first();
            return $this->view('mail.client_exists', [
                    'body' => $content->Message,
                    'firstName' => $this->firstName,
                    'lastName' => $this->lastName,
                    'phone' => $this->phone,
                    'email' => $this->email,
                ])->from(config('mail.from.address'))
                ->to($this->receivers)
                ->subject($content->Subject);
        } catch (\Exception $e) {
            \Log::info($e->getMessage());
        }
    }
}
