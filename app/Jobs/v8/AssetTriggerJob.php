<?php

namespace App\Jobs\v8;

use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class AssetTriggerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var int
     */
    public $tries = 5;

    /**
     * @var int
     */
    public $timeout = 50000;

    /**
     * @var mixed
     */
    public $clientId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($clientId = null)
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
        Artisan::call('updateChart');
    }

    /**
     * error handling
     */
    public function failed(Exception $e)
    {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
