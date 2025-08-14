<?php

namespace App\Jobs\v7;

use App\Mail\ShareAithenticExperience as MailShareAithenticExperience;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class ShareAithenticExperienceV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var string
     */
    protected $receiverEmail;

    /**
     * @var string
     */
    protected $senderEmail;

    /**
     * @var string
     */
    protected $senderName;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($receiverEmail, $senderName, $senderEmail)
    {
        $this->receiverEmail = $receiverEmail; 
        $this->senderEmail = $senderEmail; 
        $this->senderName = $senderName; 
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        Mail::send(new MailShareAithenticExperience($this->senderName, $this->receiverEmail));
    }
}
