<?php

namespace App\Jobs\v8\MetaDataAsset;

use App\Mail\ExportMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class AssetExportMailJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, Dispatchable, SerializesModels;

    protected $user;
    protected $url;

    /**
     * Create a new job instance.
     */
    public function __construct($userId, $url)
    {
        $this->user = $userId;
        $this->url = $url;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Mail::send(new ExportMail($this->user, $this->url));
    }
}
