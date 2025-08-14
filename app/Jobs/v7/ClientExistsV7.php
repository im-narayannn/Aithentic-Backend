<?php

namespace App\Jobs\v7;

use App\Mail\ClientExists as MailClientExists;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class ClientExistsV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $firstName;
    protected $lastName;
    protected $email;
    protected $phone;
    protected $receivers;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($firstName, $lastName, $phone, $email, $receivers)
    {
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->phone = $phone;
        $this->email = $email;
        $this->receivers = $receivers;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        Mail::send(new MailClientExists($this->receivers, $this->firstName, $this->lastName, $this->email, $this->phone));
    }

    /**
     * Log any error occurred
     */
    public function fail($exception = null)
    {
        \Log::info($exception->getMessage());
    }
}
