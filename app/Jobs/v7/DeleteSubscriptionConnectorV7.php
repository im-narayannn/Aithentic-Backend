<?php

namespace App\Jobs\v7;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\HttpFoundation\Response;

class DeleteSubscriptionConnectorV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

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
     *
     * @return void
     */
    public function handle()
    {
        $endpoint = config('app.delete_connector');
        $client = new \GuzzleHttp\Client();

        $productIds = \DB::connection('mysql_sip')->table('SipIntegrationClient')->where('ClientId', $this->clientId)
                                    ->where('ProductTenantId', '<>', '')
                                    ->pluck('BrandProductId')->toArray();
        foreach($productIds as $product) {
            $response = $client->request('GET', $endpoint, ['query' => [
                'clientId' => $this->clientId,
                'brandProductId' => $product,
                'status' => 'Deleted'
            ]]);
            $statusCode = $response->getStatusCode();
            if($statusCode != Response::HTTP_OK) {
                \Log::error('Error deleting schedulers, please check API');
            }
        }
    }

    /**
     * Log any error occurred
     */
    public function fail($exception = null)
    {
        \Log::info($exception->getMessage());
    }
}
