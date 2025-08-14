<?php

namespace App\Jobs\v7;

use App\Mail\SubscriptionLimitExceed;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class LimitExceedEmailV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var integer
     */
    protected $clientId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($clientId)
    {
        $this->clientId = $clientId;
    }

    /**
     * Execute the job.
     *s
     * @return void
     */
    public function handle()
    {
        $logo = Storage::disk('s3')->url('Aithentic-Logo/logo.png');
        $clip = Storage::url('SuggestedArticles/' . 'Copyboard.png');
        $userIds = UserClientLink::where('ClientId', $this->clientId)->pluck('UserId')->toArray();
        $userRoleId = UserRoleLink::whereIn('UserId', $userIds)
            ->whereIn('RoleId', [UserRole::ENDUSERSUBSCRIBER, UserRole::MANUSUBSCRIBER, UserRole::SUPPLIERSUBSCRIBER, UserRole::SUPPORTSUBSCRIBER])
            ->first('UserId');

        // $roleName = UserRoleLink::whereIn(['RoleId', [UserRole::ENDUSERSUBSCRIBER , UserRole::MANUSUBSCRIBER]] ,  [4 ,8])->pluck('UserId')->toArray();
        $userEmail = User::whereIn('UserId', $userRoleId)->first()->Email;
        if ($userEmail) {

            Mail::send(new SubscriptionLimitExceed($userEmail, $logo, $clip));
        }
    }
}
