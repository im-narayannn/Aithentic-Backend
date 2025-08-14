<?php

namespace App\Jobs\v7;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use App\Mail\CreditCardExpireSoon;

class CreditCardExpiresV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    protected $email;
    protected $card;
    protected $month;

    public function __construct($email,$card,$month)
    {
        $this->email = $email;
        $this->card = $card;
        $this->month = $month;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        
        //Mail::send(new CreditCardExpireSoon($this->email, $this->card,$this->month));
    }
}
