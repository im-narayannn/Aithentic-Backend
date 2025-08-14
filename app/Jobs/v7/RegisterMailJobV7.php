<?php

namespace App\Jobs\v7;

use App\Mail\RegisterMail;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class RegisterMailJobV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $details;
    protected $token;
    protected $type;
    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($details, $token, $type)
    {
        $this->details = $details;
        $this->token = $token;
        $this->type = $type;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        Mail::send(new RegisterMail($this->details, $this->token, $this->type));
    }

    public function failed(Exception $e) {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
