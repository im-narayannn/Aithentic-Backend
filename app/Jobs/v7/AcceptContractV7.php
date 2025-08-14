<?php

namespace App\Jobs\v7;

use App\Mail\AcceptContract as MailAcceptContract;
use App\Models\Company\CompanyContact;
use App\Models\User\UserInviteEmail;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AcceptContractV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $contactIds;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($contactIds)
    {
        $this->contactIds = $contactIds;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        foreach ($this->contactIds as $contactId) {
            $token = Str::random(60);
            $email = CompanyContact::find($contactId)->ContactEmail;
            UserInviteEmail::create(['UserType' => 'Contract', 'Email' => $email, 'Token' => $token, 'CreatedAt' => Carbon::now('UTC')]);
            Mail::send(new MailAcceptContract($email, $token));
        }
    }
}
