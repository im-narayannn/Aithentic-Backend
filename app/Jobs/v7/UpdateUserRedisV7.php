<?php

namespace App\Jobs\v7;

use App\Models\User\User;
use App\Services\v7\Authenticate;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class UpdateUserRedisV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $userId;
    protected $auth;
    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId)
    {
        $this->userId = $userId;
        $this->auth = new Authenticate();
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $userDetails = User::find($this->userId);
        $user = User::find($this->userId);
        $updatedDetails = $this->auth->userDetails($userDetails);
        Redis::set('user:' . $this->userId, json_encode(collect($user)->merge($updatedDetails)));
    }

    public function failed(Exception $e) {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
