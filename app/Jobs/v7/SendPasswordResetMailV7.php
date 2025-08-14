<?php

namespace App\Jobs\v7;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class SendPasswordResetMailV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $userId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId)
    {
       $this->userId = $userId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        // Construct the URL for Keycloak token endpoint
        $tokenUrl = config('services.keycloak.base_url').'/realms/master/protocol/openid-connect/token';
        
        // Request an access token using client credentials
        $tokenResponse = Http::asForm()->post($tokenUrl, [
            'client_id' => config('services.keycloak.client_id'),
            'client_secret' => config('services.keycloak.client_secret'),
            'grant_type' => 'client_credentials',
        ]);

        // Construct the URL for the Keycloak realm and client
        $realmBaseUrl = config('services.keycloak.base_url').'/admin/realms/'.config('services.keycloak.realm_id');
        
        // Construct the URL for Keycloak users
        $userUrl = $realmBaseUrl.'/users';

        // Extract the access token from the token response
        $accessToken = json_decode($tokenResponse->body())->access_token;
        $sendEmailUrl = $userUrl.'/'.$this->userId.'/execute-actions-email?lifespan=259200';

        Http::withToken($accessToken)->put($sendEmailUrl, [
                "UPDATE_PASSWORD"
        ]);
    }
}
