<?php

namespace App\Jobs\v7;

use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;

class ContractV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $req;
    protected $contract;
    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($contract)
    {
        $this->contract = $contract;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $client = new GuzzleClient();
        $files = $client->post(
            config('app.block_chain_url') . '/contract',
            array(
                'form_params' => array(
                    "ContractId" =>  $this->contract->ContractId,
                    "IsDynamic"=> $this->contract->IsDynamic,
                    "CompanyIdTo" => $this->contract->CompanyIdTo,
                    "ClientIdTo" => $this->contract->ClientIdTo,
                    "CompanyIdFrom" => $this->contract->CompanyIdFrom,
                    "ClientIdFrom" =>  $this->contract->CompanyIdFrom,
                    "ContractStatusId" =>  $this->contract->ContractStatusId,
                    "ContractPermissionId" =>  $this->contract->ContractPermissionId,
                    "ContractIdReference" =>  $this->contract->ContractIdReference,
                    "ContractDescription" =>  $this->contract->ContractDescription,
                    "StartDate" =>  $this->contract->StartDate,
                    "EndDate" =>  $this->contract->EndDate,
                    "SubscriptionId" =>  $this->contract->SubscriptionId,
                    "ContractTypeId" =>  $this->contract->ContractTypeId,
                    "ContractTermId" =>  $this->contract->ContractTermId,
                    "ClientFromAuthorized" =>  $this->contract->ClientFromAuthorized,
                    "ClientFromAcknowledged" =>  $this->contract->ClientFromAcknowledged,
                    "ClientToAuthorized" =>  $this->contract->ClientToAuthorized,
                    "ClientToAcknowledged" =>  $this->contract->ClientToAcknowledged,
                    "CreatedBy" =>  $this->contract->CreatedBy,
                    "UpdatedBy" =>  $this->contract->UpdatedBy,
                    "ExpireDt" =>  $this->contract->ExpireDt,
                    "ContractBrand" => $this->contract->brands ?? [],
                    "ContractLocation" => $this->contract->locations ?? [],
                    "ContractItemTech" => $this->contract->technologies ?? [],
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
