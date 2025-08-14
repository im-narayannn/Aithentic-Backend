<?php

namespace App\Jobs\v7;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class RemoveTechFilesV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var array
     */
    protected $keys;

    /**
     * @var mixed
     */
    protected $awsFolderNamePath;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($keys, $awsFolderNamePath)
    {
        $this->keys = $keys;
        $this->awsFolderNamePath = $awsFolderNamePath;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            foreach ($this->keys as $key) {
                // Check the file's location to determine if it is present in the public or private bucket
                if (Storage::disk(S3_PUBLIC_BUCKET)->exists('TechnologyDocs/' . $key)) {
                    Storage::disk(S3_PUBLIC_BUCKET)->delete('TechnologyDocs/' . $key);
                } else {
                    Storage::disk(S3_PRIVATE_BUCKET)->delete($this->awsFolderNamePath . $key);
                }
            }
        } catch (\Exception $e) {
            \Log::info($e->getMessage());
            throw new \Exception($e->getMessage());
        }
    }
}
