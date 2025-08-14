<?php

namespace App\Jobs\v8;

use App\Services\Traits\v8\ProjectConstantTrait;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendAIdentifyWebhook implements ShouldQueue {
    use Dispatchable,
        InteractsWithQueue,
        Queueable,
        SerializesModels,
        ProjectConstantTrait;

    protected $clientId;
    protected $aadBrandId;
    protected $aadProductId;

    /**
     * Create a new job instance.
     */
    public function __construct($clientId) {
        $this->clientId = $clientId;
        $this->aadBrandId = config('connector.aad.brandId');
        $this->aadProductId = config('connector.aad.productId');
    }

    /**
     * Execute the job.
     */
    public function handle(): void {
        try {
            $error = null;

            if (!$this->clientId) {
                $error = "Failed webhook: Client ID is not set.";
            }

            $brandProductId = $error ? null : retrieveBrandProduct(
                $this->aadProductId,
                $this->aadBrandId
            )?->BrandProductId;

            if (!$error && !$brandProductId) {
                $error = "Failed webhook: AAD BrandProductId not found. Client ID: {$this->clientId}";
            }

            $isClientExists = false;
            if (!$error) {
                $isClientExists = DB::connection($this->sipConnection)->table('SipWorker')
                    ->where([
                        'BrandProductId' => $brandProductId,
                        'ClientId' => $this->clientId
                    ])->exists();

                if ($isClientExists) {
                    $error = "Skipping webhook: Client already exists. Client ID: {$this->clientId}";
                }
            }

            $envIndex = $error ? null : config('app.env_index');
            if (!$error && !$envIndex) {
                $error = "Failed webhook: Environment index is not set in the configuration. Client ID: {$this->clientId}";
            }

            if ($error) {
                $this->logMessages('error', $error);
                return;
            }

            $url = config('connector.aad.webhookUrl');
            $payload = [
                'client_id' => $this->clientId,
                'environment' => $envIndex,
            ];

            if (!$url) {
                $this->logMessages('error', "Failed webhook: Webhook URL is not set in the configuration. Client ID: {$this->clientId}");
                return;
            }

            $this->logMessages('info', "Sending webhook for client ID: {$this->clientId} to URL: {$url} with payload: " . json_encode($payload));
            $response = Http::post($url, $payload);

            if ($response->successful()) {
                $this->logMessages('info', "Webhook executed successfully for Client ID: {$this->clientId}");
            } else {
                $this->logMessages(
                    'error',
                    "Failed to execute webhook for Client ID: {$this->clientId}. Status: {$response->status()}, Body: {$response->body()}"
                );
            }
        } catch (\Exception $e) {
            $this->logMessages('error', "Exception for client ID {$this->clientId}: {$e->getMessage()}");
        }
    }


    public function logMessages($type, $message): void {
        Log::channel('aidentify-webhook')
            ->{$type}('SendAIdentifyWebhook ' . ucfirst($type) . ': ' . $message);
    }
}
