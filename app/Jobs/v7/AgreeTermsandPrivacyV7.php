<?php

namespace App\Jobs\v7;

use App\Services\v7\Register;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;

class AgreeTermsandPrivacyV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $userId;
    protected $registerService;
    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId)
    {
        $this->userId = $userId;
        $this->registerService = new Register();
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $terms = $this->registerService->getPrivacyPolicyOrTermsAndConditions('terms');
        $privacy = $this->registerService->getPrivacyPolicyOrTermsAndConditions('privacy');
        $client = new GuzzleClient();
        $files = $client->post(
            config('app.block_chain_url') . '/term-of-use',
            array(
                'form_params' => array(
                    'user_id' => $this->userId,
                    'term_of_use' => $terms,
                    'privacy_policy' => $privacy,
                )
            )
        );
        if ($files->getStatusCode() == 200) {
            $response = $files->getBody()->getContents();
            if ($response) {
                $response = json_decode($response, true);

                return $response;
            }
        }
    }

    public function failed(Exception $e) {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
