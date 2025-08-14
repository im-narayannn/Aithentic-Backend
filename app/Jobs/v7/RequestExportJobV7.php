<?php

namespace App\Jobs\v7;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;

class RequestExportJobV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var string
     */
    protected $module ='';

    /**
     * @var string
     */
    protected $mode = '';

    /**
     * @var request
     */
    protected $request;

    /**
     * @var client
     */
    protected $client;

    /**
     * @var user
     */
    protected $user;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($request, $user, $module,$mode = 'bulk')
    {
        $this->module = $module;
        $this->mode = $mode;
        $this->request = $request;
        $this->user = $user;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        Artisan::call('aithentic:export-file', [
            '--name' => $this->module,
            '--mode' => $this->mode,
            '--request' => $this->request,
            '--user' => $this->user
        ]);
    }
}
